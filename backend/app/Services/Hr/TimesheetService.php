<?php

namespace App\Services\Hr;

use App\Models\Accounting\Employee;
use App\Models\Hr\Timesheet;
use App\Models\User;
use App\Services\Payroll\InputQueue;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Weekly timesheets. Columns: normal hours, overtime at 1.5×, Sunday / 2× overtime, and hours worked on a public holiday
 * (paid double in total: the normal hour plus an extra 1×). Approved sheets become payroll inputs:
 *  - hourly staff: hours worked; daily staff: days worked; salaried staff: only the overtime and public-holiday extra;
 *  - a week that crosses a month end is split by month for monthly-paid staff.
 */
class TimesheetService
{
    public const SOURCE = 'timesheet';

    public static function weekStart(Carbon|string $date): Carbon
    {
        return Carbon::parse($date)->startOfDay()->startOfWeek(Carbon::MONDAY);
    }

    /** The employee's sheet for the week (created as a draft with the expected hours filled in). */
    public function open(Employee $e, Carbon|string $date): Timesheet
    {
        $ws = self::weekStart($date);
        if ($ws->gt(now()->addWeeks(1))) {
            throw ValidationException::withMessages(['week' => 'Timesheets can be captured up to next week.']);
        }

        return DB::transaction(function () use ($e, $ws) {
            $sheet = Timesheet::query()->firstOrCreate(['employee_id' => $e->id, 'week_start' => $ws->toDateString()], ['status' => 'draft']);
            if ($sheet->entries()->count() === 0) {
                $leave = app(LeaveService::class);
                $dpw = (float) ($e->days_per_week ?: 5);
                for ($i = 0; $i < 7; $i++) {
                    $d = $ws->copy()->addDays($i);
                    $works = $d->dayOfWeekIso <= 5 || ($d->dayOfWeekIso === 6 && $dpw >= 5.5) || ($d->dayOfWeekIso === 7 && $dpw >= 6.5);
                    $onLeave = $leave->inPeriod($e, $d, $d)['by_type'] !== [];
                    $inEmployment = (! $e->start_date || $d->gte($e->start_date)) && (! $e->end_date || $d->lte($e->end_date));
                    $hours = $works && $inEmployment && ! $onLeave && ! PublicHolidays::is($d) ? (float) ($e->hours_per_day ?: 8) : 0;
                    $sheet->entries()->create(['date' => $d->toDateString(), 'normal_hours' => $hours,
                        'note' => PublicHolidays::name($d) ?? ($onLeave ? 'On leave' : null)]);
                }
                $this->totals($sheet);
            }

            return $sheet->fresh('entries');
        });
    }

    /** @param  array<int, array{date: string, normal_hours?: float, ot15_hours?: float, ot20_hours?: float, ph_hours?: float, note?: string}>  $rows */
    public function save(Timesheet $sheet, array $rows, ?string $note = null): Timesheet
    {
        if (! in_array($sheet->status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'This timesheet is '.Timesheet::STATUSES[$sheet->status].' and can\'t be changed.']);
        }
        $ws = $sheet->week_start;
        $byDate = [];
        foreach ($rows as $row) {
            $d = Carbon::parse($row['date'] ?? '')->toDateString();
            if ($d < $ws->toDateString() || $d > $ws->copy()->addDays(6)->toDateString()) {
                continue;
            }
            $vals = [];
            foreach (['normal_hours', 'ot15_hours', 'ot20_hours', 'ph_hours'] as $k) {
                $v = (float) ($row[$k] ?? 0);
                if ($v < 0 || $v > 24) {
                    throw ValidationException::withMessages(['rows' => 'Hours must be between 0 and 24 ('.Carbon::parse($d)->format('D j M').').']);
                }
                $vals[$k] = round($v, 2);
            }
            if (array_sum($vals) > 24) {
                throw ValidationException::withMessages(['rows' => 'More than 24 hours on '.Carbon::parse($d)->format('D j M').'.']);
            }
            if ($vals['ph_hours'] > 0 && ! PublicHolidays::is($d)) {
                throw ValidationException::withMessages(['rows' => Carbon::parse($d)->format('D j M').' is not a public holiday — use normal or overtime hours.']);
            }
            $byDate[$d] = $vals + ['note' => isset($row['note']) ? mb_substr((string) $row['note'], 0, 255) : null];
        }

        return DB::transaction(function () use ($sheet, $byDate, $note) {
            foreach ($byDate as $date => $vals) {
                $sheet->entries()->updateOrCreate(['date' => $date], $vals);
            }
            $sheet->note = $note;
            $sheet->save();
            $this->totals($sheet);

            return $sheet->fresh('entries');
        });
    }

    private function totals(Timesheet $sheet): void
    {
        $en = $sheet->entries()->get();
        $sheet->update(['normal_hours' => round($en->sum('normal_hours'), 2), 'ot15_hours' => round($en->sum('ot15_hours'), 2),
            'ot20_hours' => round($en->sum('ot20_hours'), 2), 'ph_hours' => round($en->sum('ph_hours'), 2)]);
    }

    public function submit(Timesheet $sheet): Timesheet
    {
        if (! in_array($sheet->status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'Already submitted.']);
        }
        if ($sheet->totalHours() <= 0) {
            throw ValidationException::withMessages(['rows' => 'Enter the hours worked before submitting.']);
        }
        $sheet->update(['status' => 'submitted', 'submitted_at' => now(), 'decision_note' => null]);
        EssAccess::notifyApprovers($sheet->employee, 'Timesheet: '.$sheet->employee->name, $sheet->label().' · '.LeaveService::fmt($sheet->totalHours()).' hours', 'timesheets');

        return $sheet->fresh();
    }

    public function approve(Timesheet $sheet, ?User $by, ?string $note = null): Timesheet
    {
        if ($sheet->status !== 'submitted') {
            throw ValidationException::withMessages(['status' => 'Only a submitted timesheet can be approved.']);
        }

        return DB::transaction(function () use ($sheet, $by, $note) {
            $sheet->update(['status' => 'approved', 'decided_by' => $by?->id, 'decided_at' => now(), 'decision_note' => $note]);
            $this->toPayroll($sheet->fresh(['entries', 'employee']), $by);
            EssAccess::notifyEmployee($sheet->employee, 'Timesheet approved', $sheet->label(), 'success', 'timesheets');

            return $sheet->fresh();
        });
    }

    public function reject(Timesheet $sheet, ?User $by, ?string $note = null): Timesheet
    {
        if ($sheet->status !== 'submitted') {
            throw ValidationException::withMessages(['status' => 'Only a submitted timesheet can be sent back.']);
        }
        $sheet->update(['status' => 'rejected', 'decided_by' => $by?->id, 'decided_at' => now(), 'decision_note' => $note]);
        EssAccess::notifyEmployee($sheet->employee, 'Timesheet sent back', $sheet->label().($note ? ' — '.$note : ''), 'danger', 'timesheets');

        return $sheet->fresh();
    }

    /** HR: take an approved sheet back to draft (withdraws its payroll inputs unless they're in a finalised payroll). */
    public function reopen(Timesheet $sheet): Timesheet
    {
        if ($sheet->status !== 'approved') {
            throw ValidationException::withMessages(['status' => 'Only an approved timesheet can be reopened.']);
        }

        return DB::transaction(function () use ($sheet) {
            app(InputQueue::class)->remove(self::SOURCE, $sheet->id);
            $sheet->update(['status' => 'draft', 'decided_by' => null, 'decided_at' => null]);

            return $sheet->fresh();
        });
    }

    private function toPayroll(Timesheet $sheet, ?User $by): void
    {
        $e = $sheet->employee;
        $basis = $e->pay_basis ?? 'salary';
        // Group the days by pay month for monthly staff (so a week across a month end is split); otherwise one group.
        $groups = $sheet->entries->groupBy(fn ($en) => ($e->pay_frequency ?? 'monthly') === 'monthly' ? $en->date->format('Y-m') : 'week');
        $queue = app(InputQueue::class);
        foreach ($groups as $entries) {
            $date = $entries->max(fn ($en) => $en->date->toDateString());
            $label = $sheet->label();
            $base = ['effective_date' => $date, 'notes' => $label, 'created_by' => $by?->id];
            $normal = round($entries->sum('normal_hours') + $entries->sum('ph_hours'), 2);
            if ($basis === 'hourly' && $normal > 0) {
                $queue->add($e, self::SOURCE, $sheet->id, $base + ['kind' => 'hours', 'quantity' => $normal]);
            }
            if ($basis === 'daily') {
                $days = $entries->filter(fn ($en) => $en->normal_hours + $en->ph_hours > 0)->count();
                if ($days > 0) {
                    $queue->add($e, self::SOURCE, $sheet->id, $base + ['kind' => 'days', 'quantity' => $days]);
                }
            }
            foreach (['ot15_hours' => 'OT15', 'ot20_hours' => 'OT20', 'ph_hours' => 'PUBHOL1'] as $col => $code) {
                $h = round($entries->sum($col), 2);
                if ($h > 0) {
                    $queue->add($e, self::SOURCE, $sheet->id, $base + ['code' => $code, 'quantity' => $h]);
                }
            }
        }
    }
}
