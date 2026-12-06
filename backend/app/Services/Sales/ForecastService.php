<?php

namespace App\Services\Sales;

use App\Models\Sales\ForecastCall;
use App\Models\Sales\Opportunity;
use App\Models\Sales\Visit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The forecast for a month or quarter, per rep: target, already won, and open deals closing in the period by
 * forecast category (commit, best case, pipeline). Reps submit a call; managers can adjust it.
 */
class ForecastService
{
    public function __construct(private TargetService $targets, private TerritoryService $territories) {}

    /** @return list<Carbon> first day of each month in the period */
    public static function months(string $month, string $range = 'month'): array
    {
        $m = TargetService::monthStart($month);
        if ($range !== 'quarter') {
            return [$m];
        }
        $q = $m->copy()->firstOfQuarter()->startOfDay();

        return [$q, $q->copy()->addMonthsNoOverflow(1), $q->copy()->addMonthsNoOverflow(2)];
    }

    public static function periodLabel(array $months): string
    {
        return count($months) === 1 ? $months[0]->format('F Y') : 'Q'.$months[0]->quarter.' '.$months[0]->format('Y').' ('.$months[0]->format('M').'–'.end($months)->format('M').')';
    }

    /** People shown: a manager sees the team (or a territory's people), a rep only themself. */
    public function people(User $viewer, ?int $territoryId = null): Collection
    {
        if (! Sales::can('manage', $viewer)) {
            return collect([$viewer]);
        }
        $reps = Sales::reps();
        if ($territoryId) {
            $ids = $this->territories->userIds($territoryId);
            $reps = $reps->whereIn('id', $ids)->values();
        }

        return $reps;
    }

    /** @param list<Carbon> $months */
    public function build(User $viewer, array $months, ?int $territoryId = null): array
    {
        $from = $months[0]->copy()->startOfDay();
        $to = end($months)->copy()->endOfMonth();
        $people = $this->people($viewer, $territoryId);
        $ids = $people->pluck('id')->all();
        $opps = fn () => Opportunity::query()->whereIn('owner_id', $ids)->when($territoryId, fn ($q) => $q->where('territory_id', $territoryId));
        $won = $opps()->where('status', 'won')->whereBetween('closed_at', [$from, $to])->get(['owner_id', 'amount']);
        $open = $opps()->where('status', 'open')->whereBetween('close_date', [$from->toDateString(), $to->toDateString()])->get(['owner_id', 'amount', 'forecast_category']);
        $calls = ForecastCall::query()->whereIn('user_id', $ids)->whereBetween('month', [$from->toDateString(), $to->toDateString()])->get();
        $visits = Visit::query()->whereIn('user_id', $ids)->where('status', 'completed')->whereBetween('checked_out_at', [$from, $to])->get(['user_id']);

        $rows = $people->map(function (User $u) use ($months, $territoryId, $won, $open, $calls, $visits) {
            $t = $this->targets->for($u->id, $months, $territoryId);
            $w = $won->where('owner_id', $u->id);
            $o = $open->where('owner_id', $u->id);
            $c = $calls->where('user_id', $u->id);
            $submitted = $c->whereNotNull('submitted_at');
            $adjusted = $c->whereNotNull('manager_amount');
            $r = [
                'id' => $u->id, 'name' => $u->name,
                'target' => $t['amount'], 'target_deals' => $t['deals'], 'target_visits' => $t['visits'],
                'won' => round($w->sum('amount'), 2), 'won_count' => $w->count(),
                'commit' => round($o->where('forecast_category', 'commit')->sum('amount'), 2),
                'best_case' => round($o->where('forecast_category', 'best_case')->sum('amount'), 2),
                'pipeline' => round($o->where('forecast_category', 'pipeline')->sum('amount'), 2),
                'call' => $submitted->isNotEmpty() ? round($submitted->sum('amount'), 2) : null,
                'call_note' => $submitted->count() === 1 ? $submitted->first()->note : null,
                'submitted_at' => $submitted->max('submitted_at'),
                // The manager's figure: adjusted months use the manager's amount, the rest the rep's call.
                'manager' => $adjusted->isNotEmpty() ? round($c->sum(fn (ForecastCall $x) => $x->manager_amount ?? $x->amount ?? 0), 2) : null,
                'manager_note' => $adjusted->count() === 1 ? $adjusted->first()->manager_note : null,
                'visits' => $visits->where('user_id', $u->id)->count(),
            ];
            $r['projected'] = round($r['won'] + $r['commit'], 2);
            $r['gap'] = round(max($r['target'] - $r['won'], 0), 2);
            $r['attainment'] = $r['target'] > 0 ? (int) round($r['won'] / $r['target'] * 100) : null;

            return $r;
        })->sortByDesc(fn ($r) => [$r['target'] > 0 || $r['won'] > 0 || $r['commit'] > 0, $r['won']])->values();

        $sum = fn (string $k) => round($rows->sum($k), 2);
        $teamTarget = Sales::can('manage', $viewer) ? $this->targets->for(null, $months, $territoryId) : ['amount' => $sum('target'), 'deals' => null, 'visits' => null];
        $tot = ['target' => $teamTarget['amount'], 'won' => $sum('won'), 'won_count' => (int) $rows->sum('won_count'), 'commit' => $sum('commit'),
            'best_case' => $sum('best_case'), 'pipeline' => $sum('pipeline'), 'visits' => (int) $rows->sum('visits'),
            'call' => $rows->whereNotNull('call')->isNotEmpty() ? $sum('call') : null,
            'manager' => $rows->whereNotNull('manager')->isNotEmpty() ? round($rows->sum(fn ($r) => $r['manager'] ?? $r['call'] ?? 0), 2) : null];
        $tot['projected'] = round($tot['won'] + $tot['commit'], 2);
        $tot['gap'] = round(max($tot['target'] - $tot['won'], 0), 2);
        $tot['attainment'] = $tot['target'] > 0 ? (int) round($tot['won'] / $tot['target'] * 100) : null;
        // How many times the open pipeline covers what is still needed (3× is a common rule of thumb).
        $openAll = $tot['commit'] + $tot['best_case'] + $tot['pipeline'];
        $tot['coverage'] = $tot['gap'] > 0 ? round($openAll / $tot['gap'], 1) : null;

        return ['label' => self::periodLabel($months), 'rows' => $rows->all(), 'total' => $tot, 'manager' => Sales::can('manage', $viewer),
            'months' => array_map(fn (Carbon $m) => $m->format('Y-m'), $months)];
    }

    /** A rep's call for a month: what they expect to have won by the end of it. */
    public function submitCall(User $u, string $month, mixed $amount, ?string $note): ForecastCall
    {
        if (! Sales::can('view', $u)) {
            throw ValidationException::withMessages(['amount' => 'Only the sales team submits forecasts.']);
        }
        $m = TargetService::monthStart($month);
        if ($m->lt(now()->startOfMonth())) {
            throw ValidationException::withMessages(['month' => 'That month is over: forecasts are for this month or later.']);
        }
        if ($amount === null || $amount === '' || (float) $amount < 0) {
            throw ValidationException::withMessages(['amount' => 'Enter the amount you expect to win (excl. VAT).']);
        }
        $c = ForecastCall::query()->firstOrNew(['user_id' => $u->id, 'month' => $m->toDateString()]);
        $c->fill(['amount' => round((float) $amount, 2), 'note' => $note ? mb_substr(trim($note), 0, 500) : null, 'submitted_at' => now()])->save();

        return $c;
    }

    /** A manager's adjusted figure for a rep's month (blank clears it). */
    public function adjust(User $by, int $userId, string $month, mixed $amount, ?string $note): ForecastCall
    {
        if (! Sales::can('manage', $by)) {
            throw ValidationException::withMessages(['manager_amount' => 'Only a sales manager can adjust a forecast.']);
        }
        if ($userId === $by->id && ! Sales::can('setup', $by)) {
            throw ValidationException::withMessages(['manager_amount' => 'Your own forecast is adjusted by a sales admin.']);
        }
        $rep = User::query()->find($userId);
        if (! $rep || ! Sales::can('view', $rep)) {
            throw ValidationException::withMessages(['manager_amount' => 'Choose someone on the sales team.']);
        }
        $m = TargetService::monthStart($month);
        $clear = $amount === null || $amount === '';
        if (! $clear && (float) $amount < 0) {
            throw ValidationException::withMessages(['manager_amount' => 'The amount can\'t be negative.']);
        }
        $c = ForecastCall::query()->firstOrNew(['user_id' => $userId, 'month' => $m->toDateString()]);
        $c->fill($clear ? ['manager_amount' => null, 'manager_note' => null, 'adjusted_by' => null, 'adjusted_at' => null]
            : ['manager_amount' => round((float) $amount, 2), 'manager_note' => $note ? mb_substr(trim($note), 0, 500) : null, 'adjusted_by' => $by->id, 'adjusted_at' => now()])->save();

        return $c;
    }
}
