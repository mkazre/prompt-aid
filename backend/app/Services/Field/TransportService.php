<?php

namespace App\Services\Field;

use App\Models\Accounting\Employee;
use App\Models\Field\Shift;
use App\Models\Hr\ExpenseClaim;
use App\Models\Hr\ExpenseClaimLine;
use App\Models\Sales\Visit;
use App\Models\User;
use App\Services\Hr\ExpenseClaimService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Transport reconciliation: taxi / fuel / own-car lines on HR expense claims, each linked to the GPS-verified visit
 * it was for, checked against the shared monthly transport budget and the day's GPS trail.
 */
class TransportService
{
    /** Claims that count against the budget (drafts and declined ones do not). */
    public const COUNTED = ['submitted', 'approved', 'paid'];

    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Field::ready() && Schema::hasColumn('hr_expense_claim_lines', 'visit_id');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }

    /** Rules for linking a claim line to a visit; returns the visit or throws. */
    public static function checkLink(int $visitId, string $category, string $date, Employee $e, ?int $claimId, int $i): Visit
    {
        $field = "lines.$i.visit_id";
        if (! in_array($category, Field::TRANSPORT, true)) {
            throw ValidationException::withMessages([$field => 'Only transport (own car, fuel, taxi) is linked to a visit.']);
        }
        $v = Visit::query()->find($visitId);
        if (! $v || ! $e->user_id || $v->user_id !== $e->user_id) {
            throw ValidationException::withMessages([$field => 'Link one of your own visits.']);
        }
        if (! $v->checked_in_at) {
            throw ValidationException::withMessages([$field => 'That visit was never checked in, so it cannot back a transport claim.']);
        }
        if ($v->checked_in_at->toDateString() !== Carbon::parse($date)->toDateString()) {
            throw ValidationException::withMessages([$field => 'That visit was on '.$v->checked_in_at->format('j M').'; use that date for the expense.']);
        }
        $twice = ExpenseClaimLine::query()->where('visit_id', $v->id)->where('category', $category)
            ->whereHas('claim', fn ($q) => $q->where('status', '!=', 'declined')->when($claimId, fn ($w) => $w->whereKeyNot($claimId)))->exists();
        if ($twice) {
            throw ValidationException::withMessages([$field => 'This visit is already on another claim for '.strtolower(ExpenseClaim::CATEGORIES[$category][0]).'.']);
        }

        return $v;
    }

    /** Your checked-in visits on recent days, for the claim form. */
    public static function visitOptions(?User $u, int $days = 62): array
    {
        if (! $u || ! self::ready()) {
            return [];
        }

        return Visit::query()->with(['customer', 'lead', 'application'])->where('user_id', $u->id)->whereNotNull('checked_in_at')
            ->where('checked_in_at', '>=', now()->subDays($days)->startOfDay())->orderByDesc('checked_in_at')->limit(200)->get()
            ->mapWithKeys(fn (Visit $v) => [$v->id => $v->checked_in_at->format('D j M H:i').' · '.$v->placeName().($v->off_site ? ' (off site)' : '')])->all();
    }

    /** What an approver needs to know about one line. @return array{ok: bool, text: string}|null (null = not transport) */
    public static function lineCheck(ExpenseClaimLine $l): ?array
    {
        if (! self::ready() || ! in_array($l->category, Field::TRANSPORT, true)) {
            return null;
        }
        if (! $l->visit_id) {
            return ['ok' => false, 'text' => 'Not linked to a GPS-verified visit'];
        }
        $v = $l->visit ?? Visit::query()->find($l->visit_id);
        if (! $v || ! $v->checked_in_at) {
            return ['ok' => false, 'text' => 'The linked visit was not checked in'];
        }

        return ['ok' => ! $v->off_site, 'text' => 'Visit '.$v->checked_in_at->format('j M H:i').' · '.$v->placeName()
            .($v->off_site ? ' · checked in '.number_format((int) $v->check_in_distance).' m from the address' : ' · on site')];
    }

    /** Budget position for the month of $date. @return array{budget: float, used: float, pending: float, left: ?float, pct: ?int} */
    public static function budgetFor(?Carbon $date = null): array
    {
        $date ??= now();
        $sums = self::lines($date->copy()->startOfMonth(), $date->copy()->endOfMonth())->groupBy(fn ($l) => $l->claim->status === 'submitted' ? 'pending' : 'used')
            ->map(fn ($g) => round($g->sum('amount'), 2));
        $budget = Field::budget();
        $used = (float) ($sums['used'] ?? 0);
        $pending = (float) ($sums['pending'] ?? 0);

        return ['budget' => $budget, 'used' => $used, 'pending' => $pending,
            'left' => $budget > 0 ? round($budget - $used - $pending, 2) : null, 'pct' => $budget > 0 ? (int) round(($used + $pending) / $budget * 100) : null];
    }

    /** Transport lines on counted claims, by expense date. */
    public static function lines(Carbon $from, Carbon $to): Collection
    {
        return ExpenseClaimLine::query()->with(['claim.employee', 'visit.customer', 'visit.lead', 'visit.application'])->whereIn('category', Field::TRANSPORT)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->whereHas('claim', fn ($q) => $q->whereIn('status', self::COUNTED))
            ->orderBy('date')->get();
    }

    /** The month's reconciliation: totals, per person, and the lines that need a question. */
    public function month(Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $lines = self::lines($from, $to);
        $shifts = Shift::query()->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])->get();
        $visits = Visit::query()->whereNotNull('checked_in_at')->whereBetween('checked_in_at', [$from, $to])->get();
        $trail = $shifts->mapWithKeys(fn (Shift $s) => [$s->user_id.'|'.$s->work_date->toDateString() => AttendanceService::trailKm($s,
            $visits->where('user_id', $s->user_id)->filter(fn (Visit $v) => $v->checked_in_at->toDateString() === $s->work_date->toDateString()))]);

        $flags = collect();
        foreach ($lines as $l) {
            $check = self::lineCheck($l);
            $uid = $l->claim->employee?->user_id;
            $day = $l->date->toDateString();
            if ($check && ! $check['ok']) {
                $flags->push(['line' => $l, 'why' => $check['text']]);
            }
            if ($uid && ! $shifts->first(fn (Shift $s) => $s->user_id === $uid && $s->work_date->toDateString() === $day)) {
                $flags->push(['line' => $l, 'why' => 'No shift check-in that day']);
            }
            $km = $trail[$uid.'|'.$day] ?? null;
            if ($l->category === 'mileage' && $l->distance_km && $km !== null && $l->distance_km > $km * 3 + 10) {
                $flags->push(['line' => $l, 'why' => number_format($l->distance_km, 1).' km claimed; the day\'s check-ins are '.number_format($km, 1).' km apart in a straight line']);
            }
        }

        $people = $lines->groupBy(fn ($l) => $l->claim->employee_id)->map(function (Collection $ls) use ($visits, $shifts, $trail) {
            $e = $ls->first()->claim->employee;
            $uid = $e?->user_id;

            return [
                'name' => $e?->name ?? '—', 'user_id' => $uid,
                'claimed' => round($ls->sum('amount'), 2),
                'pending' => round($ls->filter(fn ($l) => $l->claim->status === 'submitted')->sum('amount'), 2),
                'km' => round($ls->sum('distance_km'), 1),
                'linked' => $ls->whereNotNull('visit_id')->count(), 'lines' => $ls->count(),
                'unlinked' => round($ls->whereNull('visit_id')->sum('amount'), 2),
                'visits' => $uid ? $visits->where('user_id', $uid)->count() : 0,
                'days' => $uid ? $shifts->where('user_id', $uid)->count() : 0,
                'gps_km' => $uid ? round($trail->filter(fn ($v, $k) => str_starts_with($k, $uid.'|'))->sum(), 1) : 0,
            ];
        })->sortByDesc('claimed')->values();

        return ['budget' => self::budgetFor($month), 'people' => $people, 'flags' => $flags, 'lines' => $lines,
            'visits' => $visits->count(), 'days' => $shifts->count()];
    }

    /** "Claim transport" from a finished visit: adds a line to this month's draft field-transport claim. */
    public function claimForVisit(Visit $v, User $u, array $d): ExpenseClaim
    {
        if ($v->user_id !== $u->id) {
            throw ValidationException::withMessages(['category' => 'Only the person who did the visit claims its transport.']);
        }
        $e = Employee::forUser($u);
        if (! $e) {
            throw ValidationException::withMessages(['category' => 'Your login is not linked to an employee record yet. Ask HR to link it, then claim.']);
        }
        if (! $v->checked_in_at) {
            throw ValidationException::withMessages(['category' => 'Check in to the visit first.']);
        }
        $title = 'Field transport · '.$v->checked_in_at->format('F Y');
        $claim = ExpenseClaim::query()->where('employee_id', $e->id)->where('status', 'draft')->where('title', $title)->with('lines')->first();
        $lines = $claim ? $claim->lines->map(fn (ExpenseClaimLine $l) => ['date' => $l->date->toDateString(), 'category' => $l->category, 'description' => $l->description,
            'amount' => $l->amount, 'vat_amount' => $l->vat_amount, 'distance_km' => $l->distance_km, 'receipt_path' => $l->receipt_path, 'receipt_name' => $l->receipt_name,
            'account_id' => $l->account_id, 'visit_id' => $l->visit_id])->values()->all() : [];
        $cat = (string) ($d['category'] ?? '');
        $lines[] = ['date' => $v->checked_in_at->toDateString(), 'category' => $cat,
            'description' => trim((string) ($d['description'] ?? '')) ?: (ExpenseClaim::CATEGORIES[$cat][0] ?? 'Transport').' · '.$v->placeName(),
            'amount' => $d['amount'] ?? null, 'vat_amount' => $d['vat_amount'] ?? 0, 'distance_km' => $d['distance_km'] ?? null,
            'receipt_path' => $d['receipt_path'] ?? null, 'receipt_name' => $d['receipt_name'] ?? null, 'visit_id' => $v->id];

        return app(ExpenseClaimService::class)->save($e, ['title' => $title, 'payout' => $claim?->payout ?? 'payroll', 'lines' => $lines], $claim);
    }
}
