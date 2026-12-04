<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Accounting\PrintController;
use App\Http\Controllers\Controller;
use App\Models\Accounting\AccountingSetting;
use App\Models\Crm\Contract;
use App\Models\Crm\LeadSource;
use App\Models\Crm\Proposal;
use App\Services\Crm\ContractService;
use App\Services\Crm\Crm;
use App\Services\Crm\LeadService;
use App\Services\Crm\ProposalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** The customer's side of the CRM: proposal and contract links, the business enquiry form, and staff print views. */
class CrmPublicController extends Controller
{
    private function ready(): void
    {
        abort_unless(Crm::ready(), 404);
    }

    /** Staff with CRM access opening the link with ?preview=1 see it without it counting as "opened" by the customer. */
    private function isStaffPreview(Request $request): bool
    {
        return $request->boolean('preview') && Auth::check() && Crm::can('view');
    }

    private function company(): array
    {
        return app(PrintController::class)->company();
    }

    public function proposal(Request $request, string $token, ProposalService $svc)
    {
        $this->ready();
        $p = Proposal::query()->with(['lines', 'customer', 'lead'])->where('token', $token)->firstOrFail();
        $preview = $this->isStaffPreview($request);
        if (in_array($p->status, ['draft', 'void'], true) && ! $preview) {
            return response()->view('crm.public.unavailable', ['what' => 'proposal', 'reason' => $p->status === 'draft' ? 'not ready yet' : 'no longer available'], 404);
        }
        if (! $preview) {
            if ($p->isOpenForDecision() && $p->valid_until && $p->valid_until->lt(now()->startOfDay())) {
                $p->update(['status' => 'expired']);
            }
            $svc->viewed($p);
        }

        return response()->view('crm.public.proposal', ['p' => $p->refresh(), 'company' => $this->company(), 'preview' => $preview, 'vat' => (float) $p->vat_total > 0])
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function proposalDecide(Request $request, string $token, ProposalService $svc)
    {
        $this->ready();
        $p = Proposal::query()->where('token', $token)->firstOrFail();
        $request->validate(['decision' => ['required', 'in:accept,decline']]);
        if ($p->isOpenForDecision() && $p->valid_until && $p->valid_until->lt(now()->startOfDay())) {
            $p->update(['status' => 'expired']);
        }
        if ($request->input('decision') === 'accept') {
            $d = $request->validate([
                'name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:190'],
                'signature' => ['required', 'string', 'max:400000'], 'agree' => ['accepted'],
            ], ['agree.accepted' => 'Tick the box to confirm you may accept on behalf of your organisation.', 'signature.required' => 'Please sign in the box.']);
            $svc->accept($p, $d, $request->ip());

            return redirect()->route('crm.proposal.show', $token)->with('done', 'accepted');
        }
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $svc->decline($p, $d['reason'] ?? null, $request->ip());

        return redirect()->route('crm.proposal.show', $token)->with('done', 'declined');
    }

    public function contract(Request $request, string $token, ContractService $svc)
    {
        $this->ready();
        $c = Contract::query()->with(['customer', 'countersigner'])->where('token', $token)->firstOrFail();
        $preview = $this->isStaffPreview($request);
        if (in_array($c->status, ['draft', 'void'], true) && ! $preview) {
            return response()->view('crm.public.unavailable', ['what' => 'contract', 'reason' => $c->status === 'draft' ? 'not ready yet' : 'no longer available'], 404);
        }
        $text = $c->signed_at ? (string) $c->content : $svc->render($c);

        return response()->view('crm.public.contract', ['c' => $c, 'html' => Crm::markdown($text), 'company' => $this->company(), 'preview' => $preview])
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function contractSign(Request $request, string $token, ContractService $svc)
    {
        $this->ready();
        $c = Contract::query()->where('token', $token)->firstOrFail();
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'title' => ['nullable', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:190'],
            'signature' => ['required', 'string', 'max:400000'], 'agree' => ['accepted'],
        ], ['agree.accepted' => 'Tick the box to confirm you have read the contract and may sign it.', 'signature.required' => 'Please sign in the box.']);
        $svc->sign($c, $d + ['agree' => true], $request->ip());

        return redirect()->route('crm.contract.show', $token)->with('done', 'signed');
    }

    /** Staff print / PDF of a proposal or contract. */
    public function print(string $kind, int $id, ContractService $svc)
    {
        $this->ready();
        abort_unless(Auth::check() && Crm::can('view'), 403);
        if ($kind === 'proposal') {
            $p = Proposal::query()->with(['lines', 'customer', 'lead'])->findOrFail($id);

            return view('crm.print.proposal', ['p' => $p, 'company' => $this->company(), 'vat' => (float) $p->vat_total > 0]);
        }
        $c = Contract::query()->with(['customer', 'countersigner'])->findOrFail($id);

        return view('crm.print.contract', ['c' => $c, 'html' => Crm::markdown($c->signed_at ? (string) $c->content : $svc->render($c)), 'company' => $this->company()]);
    }

    /** /business: practices, pharmacies and companies ask about working with us. */
    public function business()
    {
        $this->ready();
        abort_unless(AccountingSetting::current()->business_form_enabled ?? true, 404);

        return view('pages.business', ['segments' => Crm::SEGMENTS, 'provinces' => Crm::PROVINCES]);
    }

    public function businessSubmit(Request $request, LeadService $leads)
    {
        $this->ready();
        abort_unless(AccountingSetting::current()->business_form_enabled ?? true, 404);
        if (filled($request->input('website_url'))) { // honeypot
            return redirect()->route('business')->with('sent', true);
        }
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'company' => ['required', 'string', 'max:160'], 'title' => ['nullable', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:190'], 'phone' => ['required', 'string', 'max:30'],
            'segment' => ['required', 'in:'.implode(',', array_keys(Crm::SEGMENTS))], 'city' => ['nullable', 'string', 'max:80'],
            'province' => ['nullable', 'in:'.implode(',', array_keys(Crm::PROVINCES))], 'interest' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:3000'], 'consent' => ['accepted'],
        ], ['consent.accepted' => 'Please agree that we may contact you about your enquiry.']);
        try {
            $lead = $leads->create([
                'name' => $d['name'], 'company' => $d['company'], 'title' => $d['title'] ?? null, 'email' => $d['email'], 'phone' => $d['phone'],
                'segment' => $d['segment'], 'city' => $d['city'] ?? null, 'province' => $d['province'] ?? null, 'consent' => true,
                'source_id' => LeadSource::idFor('Website enquiry'),
                'description' => trim(($d['interest'] ?? '') ? 'Interested in: '.$d['interest']."\n\n".($d['message'] ?? '') : ($d['message'] ?? '')) ?: null,
            ], null, 'web_form');
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }
        Crm::notify(Crm::staff(), 'New business enquiry: '.$lead->label(), Crm::SEGMENTS[$lead->segment] ?? 'From the website',
            \App\Filament\Resources\Crm\Leads\LeadResource::getUrl('index', ['search' => $lead->reference], panel: 'admin'));

        return redirect()->route('business')->with('sent', true);
    }
}
