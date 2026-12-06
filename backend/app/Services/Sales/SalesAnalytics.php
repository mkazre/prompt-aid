<?php

namespace App\Services\Sales;

use App\Filament\Resources\Sales\Approvals\ApprovalResource;
use App\Models\Sales\Approval;
use App\Models\Sales\Opportunity;
use App\Models\Sales\Stage;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Figures for the sales dashboard: a rep sees their own deals, a manager the whole team. */
class SalesAnalytics
{
    public function dashboard(User $u): array
    {
        $q = fn () => Sales::visible(Opportunity::query(), $u);
        $m0 = now()->startOfMonth();
        $m1 = now()->endOfMonth();
        $open = $q()->open()->get(['id', 'amount', 'probability', 'stage_id', 'close_date', 'forecast_category']);
        $monthOpen = $open->filter(fn (Opportunity $o) => $o->close_date && $o->close_date->between($m0->copy()->startOfDay(), $m1));
        $wonMonth = $q()->where('status', 'won')->whereBetween('closed_at', [$m0, $m1])->get(['id', 'amount', 'owner_id']);
        $closed90 = $q()->whereIn('status', ['won', 'lost'])->where('closed_at', '>=', now()->subDays(90))->get(['status', 'amount', 'created_at', 'closed_at']);
        $won90 = $closed90->where('status', 'won');

        $stages = Stage::ordered()->reject(fn (Stage $s) => $s->isClosed() || ! $s->is_active)->values()->map(function (Stage $s) use ($open) {
            $in = $open->where('stage_id', $s->id);

            return ['name' => $s->name, 'color' => $s->color, 'count' => $in->count(), 'amount' => round($in->sum('amount'), 2),
                'weighted' => round($in->sum(fn (Opportunity $o) => $o->weighted()), 2)];
        })->all();

        // Twelve months: new pipeline created vs won, for the trend charts and the "than last month" deltas.
        $from = now()->subMonthsNoOverflow(11)->startOfMonth();
        $wonByMonth = $q()->where('status', 'won')->where('closed_at', '>=', $from)->get(['amount', 'closed_at'])
            ->groupBy(fn (Opportunity $o) => $o->closed_at->format('Y-m'));
        $newByMonth = $q()->where('created_at', '>=', $from)->get(['amount', 'created_at'])
            ->groupBy(fn (Opportunity $o) => $o->created_at->format('Y-m'));
        $lostByMonth = $q()->where('status', 'lost')->where('closed_at', '>=', $from)->get(['closed_at'])
            ->groupBy(fn (Opportunity $o) => $o->closed_at->format('Y-m'));
        $monthly = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = now()->subMonthsNoOverflow($i);
            $k = $m->format('Y-m');
            $w = $wonByMonth->get($k, collect());
            $n = $newByMonth->get($k, collect());
            $monthly[] = ['label' => $m->format('M'), 'full' => $m->format('F Y'),
                'won' => round($w->sum('amount'), 2), 'won_count' => $w->count(),
                'created' => round($n->sum('amount'), 2), 'created_count' => $n->count(),
                'lost_count' => $lostByMonth->get($k, collect())->count()];
        }

        $manager = Sales::can('manage', $u);
        $target = app(TargetService::class)->for($manager ? null : $u->id, [now()->startOfMonth()])['amount'];
        $visits = fn () => VisitService::visible(\App\Models\Sales\Visit::query(), $u);

        return [
            'manager' => $manager,
            'open_count' => $open->count(),
            'pipeline' => round($open->sum('amount'), 2),
            'weighted' => round($open->sum(fn (Opportunity $o) => $o->weighted()), 2),
            'won_month' => round($wonMonth->sum('amount'), 2),
            'won_month_count' => $wonMonth->count(),
            'win_rate' => $closed90->count() ? (int) round($won90->count() / $closed90->count() * 100) : null,
            'avg_deal' => $won90->count() ? round($won90->avg('amount'), 2) : null,
            'cycle_days' => $won90->count() ? (int) round($won90->avg(fn (Opportunity $o) => $o->created_at->diffInDays($o->closed_at))) : null,
            'closing_count' => $monthOpen->count(),
            'closing_amount' => round($monthOpen->sum('amount'), 2),
            'overdue' => $open->filter(fn (Opportunity $o) => $o->isOverdue())->count(),
            // This month's forecast: already won, then open deals closing this month by category.
            'forecast' => [
                'won' => round($wonMonth->sum('amount'), 2),
                'commit' => round($monthOpen->where('forecast_category', 'commit')->sum('amount'), 2),
                'best_case' => round($monthOpen->where('forecast_category', 'best_case')->sum('amount'), 2),
                'pipeline' => round($monthOpen->where('forecast_category', 'pipeline')->sum('amount'), 2),
            ],
            'target' => $target,
            'target_pct' => $target > 0 ? (int) round($wonMonth->sum('amount') / $target * 100) : null,
            'visits_week' => $visits()->where('status', 'completed')->where('checked_out_at', '>=', now()->startOfWeek())->count(),
            'visits_today' => $visits()->whereIn('status', ['planned', 'in_progress'])->whereBetween('planned_at', [now()->startOfDay(), now()->endOfDay()])->count(),
            'visits_off_site' => $visits()->where('status', 'completed')->where('checked_out_at', '>=', now()->startOfWeek())->where('off_site', true)->count(),
            'stages' => $stages,
            'monthly' => $monthly,
            'closing' => $q()->open()->with(['customer', 'owner', 'stage'])->whereDate('close_date', '<=', $m1->toDateString())->orderBy('close_date')->limit(10)->get(),
            'approvals' => $manager ? ApprovalResource::forMe(Approval::query())->count() : 0,
            'my_waiting' => Approval::query()->where('status', 'pending')->where('requested_by', $u->id)->count(),
            'leaders' => $manager ? $wonMonth->groupBy('owner_id')->map(fn ($g, $id) => ['name' => User::query()->whereKey($id)->value('name') ?? '—', 'count' => $g->count(),
                'amount' => round($g->sum('amount'), 2)])->sortByDesc('amount')->take(5)->values()->all() : [],
        ];
    }
}
