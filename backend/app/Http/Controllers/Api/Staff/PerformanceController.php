<?php

namespace App\Http\Controllers\Api\Staff;

use App\Models\Sales\Commission;
use App\Models\Sales\Opportunity;
use App\Models\Sales\Visit;
use App\Services\Sales\CommissionService;
use App\Services\Sales\Sales;
use App\Services\Sales\TargetService;
use App\Services\Team\Scorecard;
use App\Services\Team\TeamChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** My KPI scorecard, sales targets and commission in the app (always the signed-in person's own). */
class PerformanceController extends StaffApiController
{
    private static function month(Request $request): Carbon
    {
        $m = (string) $request->query('month', '');

        return (preg_match('/^\d{4}-\d{2}$/', $m) ? Carbon::createFromFormat('Y-m-d', $m.'-01') : now())->startOfMonth();
    }

    /** GET /api/staff/performance?month=YYYY-MM */
    public function show(Request $request, Scorecard $scorecards, TargetService $targets): JsonResponse
    {
        $u = $this->me($request);
        $month = self::month($request);
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth()->endOfDay();

        $card = null;
        if (TeamChat::ready()) {
            $c = $scorecards->compute($u, $month);
            $card = ['score' => $c['score'], 'band' => $c['band'][0], 'band_color' => $c['band'][1], 'rows' => array_values(array_map(
                fn ($k, $r) => ['key' => $k] + $r, array_keys($c['rows']), $c['rows'])), 'extra' => $c['extra']];
        }

        $sales = null;
        if (Sales::can('view', $u)) {
            $t = $targets->for($u->id, [$month]);
            $won = Opportunity::query()->where('owner_id', $u->id)->where('status', 'won')->whereBetween('closed_at', [$from, $to]);
            $sales = [
                'target' => $t['amount'], 'target_deals' => $t['deals'], 'target_visits' => $t['visits'],
                'won' => round((float) (clone $won)->sum('amount'), 2), 'won_deals' => (clone $won)->count(),
                'visits' => Visit::query()->where('user_id', $u->id)->where('status', 'completed')->whereBetween('checked_in_at', [$from, $to])->count(),
                'open_pipeline' => round((float) Opportunity::query()->open()->where('owner_id', $u->id)->sum('amount'), 2),
            ];
        }

        $commission = null;
        if (CommissionService::ready() && ($plan = CommissionService::planFor($u))) {
            $rows = Commission::query()->with(['opportunity.customer'])->where('user_id', $u->id)->where('status', '!=', 'void')
                ->orderByDesc('earned_on')->orderByDesc('id')->limit(30)->get();
            $commission = ['plan' => $plan['plan']->name, 'totals' => CommissionService::totals($u->id, null),
                'items' => $rows->map(fn (Commission $c) => ['id' => $c->id, 'date' => $c->earned_on?->toDateString(), 'deal' => $c->opportunity?->label(),
                    'customer' => $c->opportunity?->customer?->name, 'amount' => (float) $c->amount, 'rate' => (float) $c->rate,
                    'status' => Commission::STATUSES[$c->status] ?? $c->status])->values()];
        }

        return response()->json([
            'month' => $month->format('Y-m'), 'month_label' => $month->format('F Y'), 'month_to_date' => $month->isSameMonth(now()),
            'scorecard' => $card, 'sales' => $sales, 'commission' => $commission,
        ]);
    }
}
