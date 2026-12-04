<?php

namespace App\Services\Hr;

use App\Models\Accounting\Employee;
use App\Models\Accounting\PayrollInput;
use App\Models\Accounting\PayrollRun;
use App\Models\Hr\LeaveAdjustment;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\LeaveType;
use App\Models\User;
use App\Services\Accounting\PayrollService;
use App\Services\Payroll\InputQueue;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave balances and requests (BCEA chapter 3).
 *  - Leave cycles run from the employee's start date (12 months for annual / family leave, 36 months for sick leave).
 *  - Entitlements are set for a 5-day week and scaled for other weeks (6-day week: 18 annual days, 36 sick days).
 *  - Days taken are working days, excluding weekends the employee doesn't work and public holidays.
 *  - Unpaid leave reduces pay in the payroll for the period it falls in (late approvals go into the next payroll).
 */
class LeaveService
{
    public const SOURCE = 'leave';

    /** Working days the employee would have worked between two dates (public holidays excluded). */
    public function workingDays(Employee $e, Carbon|string $from, Carbon|string $to): float
    {
        $f = Carbon::parse($from)->startOfDay();
        $t = Carbon::parse($to)->startOfDay();
        if ($t->lt($f)) {
            return 0;
        }
        $holidays = PublicHolidays::between($f, $t);
        $dpw = (float) ($e->days_per_week ?: 5);
        $n = 0;
        for ($d = $f->copy(); $d->lte($t); $d->addDay()) {
            $dow = $d->dayOfWeekIso;
            $works = $dow <= 5 || ($dow === 6 && $dpw >= 5.5) || ($dow === 7 && $dpw >= 6.5);
            if ($works && ! isset($holidays[$d->toDateString()])) {
                $n++;
            }
        }

        return (float) $n;
    }

    public function daysFor(Employee $e, Carbon|string $from, Carbon|string $to, bool $halfDay = false): float
    {
        $days = $this->workingDays($e, $from, $to);

        return $halfDay && $days >= 1 ? 0.5 : $days;
    }

    private function scale(Employee $e): float
    {
        return max((float) ($e->days_per_week ?: 5), 1) / 5;
    }

    private function anchor(Employee $e): Carbon
    {
        return ($e->start_date ?? Carbon::create(now()->year, 1, 1))->copy()->startOfDay();
    }

    /** [start, end] of the leave cycle (of $months) that contains $date. */
    public function cycle(Employee $e, int $months, Carbon $date): array
    {
        $start = $this->anchor($e);
        if ($date->lt($start)) {
            return [$start, $start->copy()->addMonthsNoOverflow($months)->subDay()];
        }
        $n = intdiv((int) $start->diffInMonths($date), $months);
        $cs = $start->copy()->addMonthsNoOverflow($n * $months);
        if ($cs->gt($date)) {
            $cs = $start->copy()->addMonthsNoOverflow(($n - 1) * $months);
        }
        $ce = $cs->copy()->addMonthsNoOverflow($months)->subDay();
        if ($ce->lt($date)) {
            $cs = $ce->copy()->addDay();
            $ce = $cs->copy()->addMonthsNoOverflow($months)->subDay();
        }

        return [$cs, $ce];
    }

    /**
     * The balance of one leave type.
     *
     * @return array{type: LeaveType, tracks: bool, cycle_start: ?Carbon, cycle_end: ?Carbon, entitlement: float, carried: float, accrued: float,
     *               taken: float, adjustments: float, pending: float, available: float, available_after_pending: float}
     */
    public function balance(Employee $e, LeaveType $t, Carbon|string|null $asOf = null, ?int $exceptRequestId = null): array
    {
        $asOf = $asOf ? Carbon::parse($asOf)->startOfDay() : now()->startOfDay();
        $requests = LeaveRequest::query()->where('employee_id', $e->id)->where('leave_type_id', $t->id)
            ->whereIn('status', ['approved', 'pending'])->when($exceptRequestId, fn ($query) => $query->whereKeyNot($exceptRequestId))->get();
        $adjustments = LeaveAdjustment::query()->where('employee_id', $e->id)->where('leave_type_id', $t->id)->get();
        $out = ['type' => $t, 'tracks' => $t->tracksBalance(), 'cycle_start' => null, 'cycle_end' => null, 'entitlement' => 0.0, 'carried' => 0.0,
            'accrued' => 0.0, 'taken' => 0.0, 'adjustments' => 0.0, 'pending' => 0.0, 'available' => 0.0, 'available_after_pending' => 0.0];

        if (! $t->tracksBalance()) {
            [$cs, $ce] = $this->cycle($e, 12, $asOf);
            $out['cycle_start'] = $cs;
            $out['cycle_end'] = $ce;
            $out['taken'] = round((float) $requests->where('status', 'approved')->filter(fn ($r) => $r->start_date->betweenIncluded($cs, $ce))->sum('days'), 2);
            $out['pending'] = round((float) $requests->where('status', 'pending')->sum('days'), 2);

            return $out;
        }

        $months = max((int) $t->cycle_months, 1);
        $full = round((float) $t->days_per_year * $this->scale($e) * ($t->accrual === 'sick_cycle' ? 1 : $months / 12), 2);
        $start = $this->anchor($e);
        $inCycle = fn (Collection $rows, Carbon $cs, Carbon $ce, string $dateField) => $rows->filter(fn ($r) => $r->{$dateField}->betweenIncluded($cs, $ce));

        $carried = 0.0;
        $cs = $start->copy();
        $guard = 0;
        while (true) {
            $ce = $cs->copy()->addMonthsNoOverflow($months)->subDay();
            $current = $asOf->betweenIncluded($cs, $ce) || $asOf->lt($cs);
            $upTo = $current ? $asOf : $ce;

            $accrued = match ($t->accrual) {
                'monthly' => round($full * min($this->completedMonths($cs, $upTo), $months) / $months, 2),
                'annual_grant' => $this->monthsOfService($e, $upTo) >= (int) $t->min_service_months ? $full : 0.0,
                'sick_cycle' => $cs->equalTo($start) && $upTo->lt($start->copy()->addMonthsNoOverflow(6))
                    ? (float) floor($this->workingDays($e, $start, $upTo) / 26) : $full,
                default => 0.0,
            };
            $taken = round((float) $inCycle($requests->where('status', 'approved'), $cs, $ce, 'start_date')->sum('days'), 2);
            $adj = round((float) $inCycle($adjustments, $cs, $ce, 'date')->sum('days'), 2);

            if ($current || ++$guard > 60) {
                $available = round($carried + $accrued - $taken + $adj, 2);
                $pending = round((float) $requests->where('status', 'pending')->sum('days'), 2);

                return array_merge($out, ['cycle_start' => $cs, 'cycle_end' => $ce, 'entitlement' => $full, 'carried' => round($carried, 2), 'accrued' => $accrued,
                    'taken' => $taken, 'adjustments' => $adj, 'pending' => $pending, 'available' => $available, 'available_after_pending' => round($available - $pending, 2)]);
            }

            $closing = $carried + $accrued - $taken + $adj;
            // Sick leave doesn't carry over; other types carry over up to the limit (negative balances always carry).
            $carried = $t->accrual === 'sick_cycle' ? min($closing, 0) : ($t->max_carry_over === null ? $closing : min($closing, (float) $t->max_carry_over));
            $cs = $ce->copy()->addDay();
        }
    }

    /** @return Collection<int, array> balances of every active leave type */
    public function balances(Employee $e, Carbon|string|null $asOf = null): Collection
    {
        return LeaveType::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get()
            ->map(fn (LeaveType $t) => $this->balance($e, $t, $asOf));
    }

    private function completedMonths(Carbon $from, Carbon $to): int
    {
        return $to->lt($from) ? 0 : (int) $from->diffInMonths($to->copy()->addDay());
    }

    private function monthsOfService(Employee $e, Carbon $at): int
    {
        return $this->completedMonths($this->anchor($e), $at);
    }

    /** Validate and save a request (pending, or approved straight away when HR captures it with $approve). */
    public function request(Employee $e, array $d, ?User $by, bool $approve = false): LeaveRequest
    {
        $type = LeaveType::query()->find($d['leave_type_id'] ?? null);
        if (! $type || ! $type->is_active) {
            throw ValidationException::withMessages(['leave_type_id' => 'Choose a leave type.']);
        }
        $from = Carbon::parse($d['start_date'])->startOfDay();
        $to = Carbon::parse($d['end_date'] ?? $d['start_date'])->startOfDay();
        if ($to->lt($from)) {
            throw ValidationException::withMessages(['end_date' => 'The last day is before the first day.']);
        }
        if ($from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['end_date' => 'A request can cover at most a year.']);
        }
        $half = (bool) ($d['half_day'] ?? false) && $from->equalTo($to);
        if ($half && ! $type->allow_half_days) {
            throw ValidationException::withMessages(['half_day' => $type->name.' can\'t be taken as half days.']);
        }
        if ($e->start_date && $from->lt($e->start_date)) {
            throw ValidationException::withMessages(['start_date' => 'This is before '.$e->name.' started ('.$e->start_date->format('j M Y').').']);
        }
        if ($e->end_date && $to->gt($e->end_date)) {
            throw ValidationException::withMessages(['end_date' => 'This is after '.$e->name.'\'s last day ('.$e->end_date->format('j M Y').').']);
        }
        $days = $this->daysFor($e, $from, $to, $half);
        if ($days <= 0) {
            throw ValidationException::withMessages(['start_date' => 'There are no working days in these dates (weekends or public holidays).']);
        }
        $clash = LeaveRequest::query()->where('employee_id', $e->id)->whereIn('status', ['pending', 'approved'])
            ->when($d['id'] ?? null, fn ($query, $id) => $query->whereKeyNot($id))
            ->whereDate('start_date', '<=', $to->toDateString())->whereDate('end_date', '>=', $from->toDateString())->with('type')->first();
        if ($clash) {
            throw ValidationException::withMessages(['start_date' => 'This overlaps '.$clash->type?->name.' already booked for '.$clash->period().'.']);
        }
        $this->assertBalance($e, $type, $from, $days, $d['id'] ?? null);

        return DB::transaction(function () use ($e, $d, $type, $from, $to, $half, $days, $by, $approve) {
            $r = LeaveRequest::query()->create([
                'employee_id' => $e->id, 'leave_type_id' => $type->id, 'start_date' => $from->toDateString(), 'end_date' => $to->toDateString(),
                'half_day' => $half, 'days' => $days, 'reason' => $d['reason'] ?? null, 'attachment_path' => $d['attachment_path'] ?? null,
                'attachment_name' => $d['attachment_name'] ?? null, 'status' => 'pending', 'created_by' => $by?->id,
            ]);
            if ($approve) {
                $this->approve($r, $by, $d['decision_note'] ?? null, notify: false);
            } else {
                EssAccess::notifyApprovers($e, 'Leave request: '.$e->name, $type->name.' · '.$r->period().' · '.self::fmt($days).' '.($days == 1 ? 'day' : 'days'), 'leave');
            }

            return $r->fresh(['type']);
        });
    }

    private function assertBalance(Employee $e, LeaveType $type, Carbon $from, float $days, ?int $exceptId): void
    {
        if (! $type->tracksBalance() || $type->allow_negative) {
            return;
        }
        $b = $this->balance($e, $type, $from->gt(now()) ? $from : now(), $exceptId);
        $left = $b['available'] - $b['pending'];
        if ($days > $left + 0.001) {
            throw ValidationException::withMessages(['start_date' => 'Not enough '.$type->name.': '.self::fmt(max($left, 0)).' '.(abs($left - 1) < 0.001 ? 'day' : 'days')
                .' available'.($b['pending'] > 0 ? ' after requests still awaiting approval' : '').', '.self::fmt($days).' requested.']);
        }
    }

    public function approve(LeaveRequest $r, ?User $by, ?string $note = null, bool $notify = true): LeaveRequest
    {
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Only a request awaiting approval can be approved.']);
        }
        $e = $r->employee;
        $type = $r->type;
        $this->assertBalance($e, $type, $r->start_date, (float) $r->days, $r->id);

        return DB::transaction(function () use ($r, $by, $note, $notify, $e, $type) {
            $r->update(['status' => 'approved', 'decided_by' => $by?->id, 'decided_at' => now(), 'decision_note' => $note]);
            $this->syncPayroll($r);
            if ($notify) {
                EssAccess::notifyEmployee($e, 'Leave approved', $type->name.' · '.$r->period(), 'success');
            }

            return $r->fresh();
        });
    }

    public function decline(LeaveRequest $r, ?User $by, ?string $note = null): LeaveRequest
    {
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Only a request awaiting approval can be declined.']);
        }
        $r->update(['status' => 'declined', 'decided_by' => $by?->id, 'decided_at' => now(), 'decision_note' => $note]);
        EssAccess::notifyEmployee($r->employee, 'Leave declined', $r->type?->name.' · '.$r->period().($note ? ' — '.$note : ''), 'danger');

        return $r->fresh();
    }

    /** Cancel: the employee can cancel a pending request or approved leave that hasn't started; HR can cancel any. */
    public function cancel(LeaveRequest $r, ?User $by, bool $asHr = false): LeaveRequest
    {
        if (! in_array($r->status, ['pending', 'approved'], true)) {
            throw ValidationException::withMessages(['status' => 'This request is already '.$r->status.'.']);
        }
        if (! $asHr && $r->status === 'approved' && $r->start_date->lte(now()->startOfDay())) {
            throw ValidationException::withMessages(['status' => 'Leave that has started can only be cancelled by HR.']);
        }

        return DB::transaction(function () use ($r, $by) {
            $wasApproved = $r->status === 'approved';
            $r->update(['status' => 'cancelled', 'decided_by' => $by?->id ?? $r->decided_by, 'decided_at' => now()]);
            if ($wasApproved) {
                app(InputQueue::class)->remove(self::SOURCE, $r->id);
                $this->recalcDraftRuns($r);
            }

            return $r->fresh();
        });
    }

    /**
     * After approval: draft payroll runs covering the leave are recalculated; unpaid leave that falls in a period that is
     * already finalised becomes an "Unpaid leave" input for the next payroll.
     */
    private function syncPayroll(LeaveRequest $r): void
    {
        $e = $r->employee;
        if (! $r->type->is_paid) {
            $late = 0.0;
            foreach ($this->finalisedPeriods($e, $r->start_date, $r->end_date) as [$ps, $pe]) {
                $late += $this->daysOfRequestBetween($r, $e, $ps, $pe);
            }
            if ($late > 0) {
                app(InputQueue::class)->add($e, self::SOURCE, $r->id, ['code' => 'UNPAID', 'quantity' => $late, 'effective_date' => $r->end_date->toDateString(),
                    'notes' => 'Unpaid leave '.$r->period().' (after that payroll closed)', 'created_by' => $r->decided_by]);
            }
        }
        $this->recalcDraftRuns($r);
    }

    private function recalcDraftRuns(LeaveRequest $r): void
    {
        $e = $r->employee;
        $runs = PayrollRun::query()->where('frequency', $e->pay_frequency ?? 'monthly')->where('status', 'draft')
            ->whereDate('period_start', '<=', $r->end_date->toDateString())->whereDate('period_end', '>=', $r->start_date->toDateString())
            ->whereHas('payslips', fn ($query) => $query->where('employee_id', $e->id))->get();
        foreach ($runs as $run) {
            app(PayrollService::class)->recalculateEmployee($run, $e->fresh());
        }
    }

    /** @return array<int, array{0: Carbon, 1: Carbon}> finalised pay periods of the employee overlapping the dates */
    private function finalisedPeriods(Employee $e, Carbon $from, Carbon $to): array
    {
        return PayrollRun::query()->where('frequency', $e->pay_frequency ?? 'monthly')->where('status', 'finalised')
            ->whereDate('period_start', '<=', $to->toDateString())->whereDate('period_end', '>=', $from->toDateString())
            ->whereHas('payslips', fn ($query) => $query->where('employee_id', $e->id))->get()
            ->map(fn (PayrollRun $run) => [$run->period_start->copy(), $run->period_end->copy()])->all();
    }

    private function daysOfRequestBetween(LeaveRequest $r, Employee $e, Carbon $from, Carbon $to): float
    {
        $f = $r->start_date->gt($from) ? $r->start_date : $from;
        $t = $r->end_date->lt($to) ? $r->end_date : $to;
        if ($t->lt($f)) {
            return 0;
        }

        return $r->half_day ? 0.5 : $this->workingDays($e, $f, $t);
    }

    /**
     * Approved leave inside a pay period, for the payslip: [paid days, unpaid days, per-type days]. Leave already sent to payroll
     * as a late "Unpaid leave" input is left out so it isn't deducted twice.
     *
     * @return array{paid: float, unpaid: float, by_type: array<string, float>}
     */
    public function inPeriod(Employee $e, Carbon $from, Carbon $to): array
    {
        $out = ['paid' => 0.0, 'unpaid' => 0.0, 'by_type' => []];
        if ($to->lt($from)) {
            return $out;
        }
        $requests = LeaveRequest::query()->with('type')->where('employee_id', $e->id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $to->toDateString())->whereDate('end_date', '>=', $from->toDateString())->get();
        $queued = PayrollInput::query()->where('source_type', self::SOURCE)->whereIn('source_id', $requests->pluck('id'))->pluck('source_id')->all();
        foreach ($requests as $r) {
            $days = $this->daysOfRequestBetween($r, $e, $from, $to);
            if ($days <= 0) {
                continue;
            }
            $out['by_type'][$r->type->name] = ($out['by_type'][$r->type->name] ?? 0) + $days;
            if ($r->type->is_paid) {
                $out['paid'] += $days;
            } elseif (! in_array($r->id, $queued, true)) {
                $out['unpaid'] += $days;
            }
        }

        return $out;
    }

    /** Opening balance or correction (+ adds days, − takes days off). */
    public function adjust(Employee $e, int $typeId, float $days, string $date, string $kind, ?string $reason, ?User $by): LeaveAdjustment
    {
        if (abs($days) < 0.01) {
            throw ValidationException::withMessages(['days' => 'Enter the number of days (negative to take days off).']);
        }

        return LeaveAdjustment::query()->create(['employee_id' => $e->id, 'leave_type_id' => $typeId, 'days' => round($days, 2), 'date' => $date,
            'kind' => $kind, 'reason' => $reason, 'created_by' => $by?->id]);
    }

    /** Annual leave owed on the last day (for the termination pay-out). */
    public function payoutDays(Employee $e, Carbon|string $lastDay): float
    {
        $total = 0.0;
        foreach (LeaveType::query()->where('is_active', true)->where('payout_on_termination', true)->get() as $t) {
            $total += max($this->balance($e, $t, $lastDay)['available'], 0);
        }

        return round($total, 2);
    }

    /** Leave liability: what the company would owe if everyone's annual leave were paid out today. */
    public function liability(Carbon|string|null $asOf = null): array
    {
        $rows = [];
        $types = LeaveType::query()->where('is_active', true)->where('accrual', '!=', 'none')->orderBy('sort')->get();
        foreach (Employee::query()->where('is_active', true)->orderBy('name')->get() as $e) {
            $bal = [];
            $payDays = 0.0;
            foreach ($types as $t) {
                $b = $this->balance($e, $t, $asOf);
                $bal[$t->code] = $b['available'];
                if ($t->payout_on_termination) {
                    $payDays += max($b['available'], 0);
                }
            }
            $rows[] = ['employee' => $e, 'balances' => $bal, 'payout_days' => round($payDays, 2), 'daily_rate' => round($e->dailyRate(), 2),
                'value' => round($payDays * $e->dailyRate(), 2)];
        }

        return ['types' => $types, 'rows' => $rows, 'total' => round(array_sum(array_column($rows, 'value')), 2)];
    }

    public static function fmt(float $days): string
    {
        return rtrim(rtrim(number_format($days, 2, '.', ''), '0'), '.');
    }
}
