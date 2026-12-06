<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Crm\Lead;
use App\Models\Sales\Agent;
use App\Models\Sales\Commission;
use App\Models\User;
use App\Services\Crm\Crm;
use App\Services\Sales\AgentService;
use App\Services\Sales\CommissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The sales agent portal on the website (/account/agent): refer a business, follow referrals, see commission.
 * Every query is pinned to the signed-in user's own active agent record.
 */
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

    private function page(string $view, string $active, Agent $a, array $data = [])
    {
        return response()->view('account.agent.'.$view, $data + ['agent' => $a, 'active' => $active])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function index(Request $request)
    {
        $a = $this->agent($request);
        try {
            app(CommissionService::class)->sync();
        } catch (\Throwable $e) {
            report($e);
        }
        $leads = $a->leads()->latest('id')->get();
        $states = $leads->map(fn (Lead $l) => AgentService::referralState($l)[0]);

        return $this->page('index', 'overview', $a, [
            'totals' => CommissionService::totals(null, $a->id),
            'referrals' => $leads->count(),
            'open' => $states->filter(fn ($s) => in_array($s, ['Received', 'We are in touch', 'In discussion'], true))->count(),
            'won' => $states->filter(fn ($s) => $s === 'Signed up')->count(),
            'recent' => $leads->take(5),
            'plan' => $a->plan,
        ]);
    }

    public function refer(Request $request)
    {
        $a = $this->agent($request);

        return $this->page('refer', 'refer', $a, ['segments' => Crm::SEGMENTS, 'provinces' => Crm::PROVINCES]);
    }

    public function storeReferral(Request $request, AgentService $svc)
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
        try {
            $lead = $svc->refer($a, $d);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('account.agent.referrals')->with('success', 'Thank you! '.$lead->company.' is registered as your referral ('.$lead->reference.'). We\'ll be in touch with them.');
    }

    public function referrals(Request $request)
    {
        $a = $this->agent($request);
        $leads = $a->leads()->latest('id')->paginate(25);
        $earned = Commission::query()->where('sales_commissions.agent_id', $a->id)->where('sales_commissions.status', '!=', 'void')
            ->join('sales_opportunities as o', 'o.id', '=', 'sales_commissions.opportunity_id')
            ->selectRaw('o.lead_id, SUM(sales_commissions.amount) as total')->groupBy('o.lead_id')->pluck('total', 'lead_id');

        return $this->page('referrals', 'referrals', $a, ['leads' => $leads, 'earned' => $earned]);
    }

    public function commission(Request $request)
    {
        $a = $this->agent($request);
        $year = (int) $request->query('year', now()->year);
        $year = $year >= 2020 && $year <= now()->year + 1 ? $year : now()->year;
        $rows = Commission::query()->with(['opportunity.customer', 'invoice', 'payout.bill'])->where('agent_id', $a->id)->where('status', '!=', 'void')
            ->whereYear('earned_on', $year)->orderByDesc('earned_on')->orderByDesc('id')->get();

        return $this->page('commission', 'commission', $a, [
            'year' => $year, 'months' => $rows->groupBy(fn ($c) => $c->earned_on->format('Y-m')),
            'totals' => CommissionService::totals(null, $a->id),
            'payouts' => $a->payouts()->with('bill')->where('status', '!=', 'cancelled')->orderByDesc('period')->limit(12)->get(),
            'years' => range(now()->year, max(2020, (int) ($a->created_at?->year ?? now()->year))),
        ]);
    }

    // ---- Invite link (no login yet) -------------------------------------------------------

    public function invite(Request $request, string $token)
    {
        $a = AgentService::invited($token);
        if (! $a) {
            return response()->view('account.agent.invite', ['a' => null], 404)->header('X-Robots-Tag', 'noindex, nofollow');
        }
        if (Auth::check() && strtolower((string) Auth::user()->email) === strtolower($a->email)) {
            try {
                app(AgentService::class)->accept($a, '', $request);
            } catch (ValidationException) {
                return response()->view('account.agent.invite', ['a' => null], 404);
            }

            return redirect()->route('account.agent.index');
        }

        return response()->view('account.agent.invite', ['a' => $a, 'existing' => User::query()->whereRaw('LOWER(email) = ?', [strtolower($a->email)])->exists()])
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function acceptInvite(Request $request, string $token, AgentService $svc)
    {
        $a = AgentService::invited($token);
        abort_unless($a, 404);
        if (User::query()->whereRaw('LOWER(email) = ?', [strtolower($a->email)])->exists()) {
            $svc->accept($a, '', $request);
            $request->session()->put('url.intended', route('account.agent.index'));

            return redirect()->route('login')->with('status', 'Your agent portal is ready. Log in with your usual Prompt Aid details.');
        }
        $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
            'accept_terms' => ['accepted'],
        ], ['accept_terms.accepted' => 'Please accept the terms of use and privacy policy to continue.']);
        $r = $svc->accept($a, (string) $request->input('password'), $request);
        Auth::login($r['user']);
        $request->session()->regenerate();

        return redirect()->route('account.agent.index')->with('success', 'Welcome! Your login is ready.');
    }
}
