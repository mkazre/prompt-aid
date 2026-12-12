<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Crm\Lead;
use App\Models\Sales\Agent;
use App\Models\Sales\Commission;
use App\Services\Crm\Crm;
use App\Services\Sales\AgentService;
use App\Services\Sales\CommissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The sales agent portal in the app (same as /account/agent): refer a business, follow referrals, see commission. */
class AgentPortalController extends Controller
{
    private function agent(Request $request): Agent
    {
        $a = AgentService::forUser($request->user());
        abort_unless($a, 403, 'You do not have access to the agent portal. Ask your Prompt Aid contact to invite you.');
        if (! $a->portal_last_seen_at || $a->portal_last_seen_at->lt(now()->subMinutes(10))) {
            $a->forceFill(['portal_last_seen_at' => now()])->saveQuietly();
        }

        return $a;
    }

    private static function referral(Lead $l, $earned = 0): array
    {
        [$state, $color] = AgentService::referralState($l) + [1 => 'gray'];

        return ['id' => $l->id, 'reference' => $l->reference, 'company' => $l->company, 'name' => $l->name, 'state' => $state, 'color' => $color,
            'created_at' => $l->created_at?->toIso8601String(), 'earned' => round((float) $earned, 2)];
    }

    /** GET /api/agent */
    public function index(Request $request): JsonResponse
    {
        $a = $this->agent($request);
        try {
            app(CommissionService::class)->sync();
        } catch (\Throwable $e) {
            report($e);
        }
        $leads = $a->leads()->latest('id')->get();
        $states = $leads->map(fn (Lead $l) => AgentService::referralState($l)[0]);

        return response()->json([
            'agent' => ['name' => $a->name, 'company' => $a->company, 'plan' => $a->plan?->name],
            'totals' => CommissionService::totals(null, $a->id),
            'referrals' => $leads->count(),
            'open' => $states->filter(fn ($s) => in_array($s, ['Received', 'We are in touch', 'In discussion'], true))->count(),
            'won' => $states->filter(fn ($s) => $s === 'Signed up')->count(),
            'recent' => $leads->take(5)->map(fn (Lead $l) => self::referral($l))->values(),
            'segments' => Crm::SEGMENTS, 'provinces' => Crm::PROVINCES,
        ]);
    }

    /** GET /api/agent/referrals */
    public function referrals(Request $request): JsonResponse
    {
        $a = $this->agent($request);
        $earned = Commission::query()->where('sales_commissions.agent_id', $a->id)->where('sales_commissions.status', '!=', 'void')
            ->join('sales_opportunities as o', 'o.id', '=', 'sales_commissions.opportunity_id')
            ->selectRaw('o.lead_id, SUM(sales_commissions.amount) as total')->groupBy('o.lead_id')->pluck('total', 'lead_id');

        return response()->json(['data' => $a->leads()->latest('id')->limit(200)->get()->map(fn (Lead $l) => self::referral($l, $earned[$l->id] ?? 0))->values()]);
    }

    /** POST /api/agent/referrals */
    public function refer(Request $request, AgentService $svc): JsonResponse
    {
        $a = $this->agent($request);
        $d = $request->validate([
            'company' => ['required', 'string', 'max:160'], 'name' => ['required', 'string', 'max:120'], 'title' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:190', 'required_without:phone'], 'phone' => ['nullable', 'string', 'max:30', 'required_without:email'],
            'segment' => ['nullable', 'in:'.implode(',', array_keys(Crm::SEGMENTS))], 'city' => ['nullable', 'string', 'max:80'],
            'province' => ['nullable', 'in:'.implode(',', array_keys(Crm::PROVINCES))], 'notes' => ['nullable', 'string', 'max:3000'],
            'consent' => ['accepted'],
        ], [
            'consent.accepted' => 'Please confirm the business agreed that Prompt Aid may contact them.',
            'email.required_without' => 'Enter an email address or a phone number.', 'phone.required_without' => 'Enter a phone number or an email address.',
        ]);
        $lead = $svc->refer($a, $d);

        return response()->json(['message' => 'Thank you! '.$lead->company.' is registered as your referral ('.$lead->reference.').', 'referral' => self::referral($lead)], 201);
    }

    /** GET /api/agent/commission?year= */
    public function commission(Request $request): JsonResponse
    {
        $a = $this->agent($request);
        $year = (int) $request->query('year', now()->year);
        $year = $year >= 2020 && $year <= now()->year + 1 ? $year : now()->year;
        $rows = Commission::query()->with(['opportunity.customer', 'payout'])->where('agent_id', $a->id)->where('status', '!=', 'void')
            ->whereYear('earned_on', $year)->orderByDesc('earned_on')->orderByDesc('id')->get();

        return response()->json([
            'year' => $year,
            'years' => range(now()->year, max(2020, (int) ($a->created_at?->year ?? now()->year))),
            'totals' => CommissionService::totals(null, $a->id),
            'items' => $rows->map(fn (Commission $c) => ['id' => $c->id, 'date' => $c->earned_on?->toDateString(), 'customer' => $c->opportunity?->customer?->name,
                'deal' => $c->opportunity?->label(), 'base' => (float) $c->base, 'rate' => (float) $c->rate, 'amount' => (float) $c->amount,
                'status' => Commission::STATUSES[$c->status] ?? $c->status])->values(),
        ]);
    }
}
