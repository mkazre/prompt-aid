<x-layout title="Proposal {{ $p->number }} · {{ $company['company_name'] ?: 'Prompt Aid' }}">
@push('meta')<meta name="robots" content="noindex, nofollow">@endpush
@php
    $done = session('done');
    $expired = $p->status === 'expired';
@endphp
<section class="pa-dark">
  <div class="pa-container" style="padding-top:48px;padding-bottom:48px;max-width:960px">
    <div class="pa-row" style="margin-bottom:14px"><span class="pa-tick"></span><span class="pa-eyebrow" style="color:var(--pa-beacon)">Proposal {{ $p->number }}</span></div>
    <h1 style="font-size:40px;margin-bottom:12px">{{ $p->subject }}</h1>
    <p style="font-size:15px;color:#B8B3A8;margin:0">
      For {{ $p->recipientName() }}{{ $p->to_name && $p->to_name !== $p->recipientName() ? ' · attention '.$p->to_name : '' }} · {{ $p->date?->format('j F Y') }}{{ $p->valid_until ? ' · valid until '.$p->valid_until->format('j F Y') : '' }}
    </p>
  </div>
</section>
<div class="pa-container" style="padding-top:32px;padding-bottom:80px;max-width:960px">
  @if ($preview)
    <div class="pa-note" style="margin-bottom:18px">Staff preview: opening this page does not count as the customer viewing it, and you cannot accept it from here.</div>
  @endif
  @if ($done === 'accepted' || ($p->status === 'accepted' && ! $done))
    <div class="pa-note" style="margin-bottom:18px;border-color:var(--pa-go);color:var(--pa-go)">
      <b>Accepted</b>{{ $p->signer_name ? ' by '.$p->signer_name : '' }}{{ $p->decided_at ? ' on '.$p->decided_at->format('j F Y \a\t H:i') : '' }}. Thank you, we will be in touch about the next steps.
    </div>
  @elseif ($done === 'declined' || $p->status === 'declined')
    <div class="pa-note" style="margin-bottom:18px">You declined this proposal. Thank you for letting us know. If you would like a different offer, just reply to our email.</div>
  @elseif ($expired)
    <div class="pa-note" style="margin-bottom:18px;border-color:var(--pa-signal);color:var(--pa-signal)">This proposal expired on {{ $p->valid_until?->format('j F Y') }}. Please contact us for an updated one.</div>
  @endif
  @if ($errors->any())
    <div class="pa-note" style="margin-bottom:18px;border-color:var(--pa-signal);color:var(--pa-signal)">{{ $errors->first() }}</div>
  @endif

  <div class="pa-pop" style="padding:32px">
    <div style="display:flex;justify-content:space-between;gap:20px;flex-wrap:wrap;margin-bottom:22px;font-size:13px;color:var(--pa-ink-soft)">
      <div><b style="font-size:16px;color:var(--pa-ink)">{{ $company['company_name'] ?: 'Prompt Aid' }}</b><div style="white-space:pre-line">{{ $company['company_address'] ?? '' }}</div></div>
      <div style="text-align:right">@if (! empty($company['vat_number']))VAT no. {{ $company['vat_number'] }}<br>@endif {{ $company['company_email'] ?? '' }}</div>
    </div>
    @include('crm._proposal_doc', ['p' => $p, 'vat' => $vat])
  </div>

  @if ($p->isOpenForDecision() && ! $preview)
    <div style="display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:24px;margin-top:28px;align-items:start" class="pa-crm-grid">
      <form method="POST" action="{{ route('crm.proposal.decide', $p->token) }}" class="pa-pop" style="padding:26px">
        @csrf
        <input type="hidden" name="decision" value="accept">
        <h2 style="font-size:22px;margin-bottom:6px">Accept this proposal</h2>
        <p style="font-size:14px;color:var(--pa-ink-soft);margin-bottom:16px">Total {{ \App\Services\Crm\Crm::money($p->total) }}{{ $vat ? ' incl. VAT' : '' }}.</p>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          <div class="pa-formrow"><label class="pa-label">Your full name</label><input class="pa-field" name="name" required maxlength="120" value="{{ old('name', $p->to_name) }}"></div>
          <div class="pa-formrow"><label class="pa-label">Email</label><input class="pa-field" type="email" name="email" maxlength="190" value="{{ old('email', $p->to_email) }}"></div>
        </div>
        @include('crm.public._signature')
        <label class="pa-check"><input type="checkbox" name="agree" value="1" required style="margin-right:6px">I accept this proposal and confirm that I may do so on behalf of {{ $p->recipientName() }}. My typed name and signature are my electronic signature.</label>
        <button type="submit" class="pa-btn pa-btn-block pa-btn-lg" style="margin-top:16px">Accept proposal</button>
      </form>
      <form method="POST" action="{{ route('crm.proposal.decide', $p->token) }}" class="pa-pop" style="padding:26px">
        @csrf
        <input type="hidden" name="decision" value="decline">
        <h3 style="margin-bottom:8px">Not for you?</h3>
        <div class="pa-formrow"><label class="pa-label">Tell us why (optional)</label><textarea class="pa-field" name="reason" rows="3" maxlength="255">{{ old('reason') }}</textarea></div>
        <button type="submit" class="pa-btn pa-btn-ghost pa-btn-block" onclick="return confirm('Decline this proposal?')">Decline</button>
      </form>
    </div>
  @endif
  @if ($p->status === 'accepted' && $p->signature)
    <div class="pa-pop" style="padding:20px;margin-top:24px;max-width:420px">
      <div style="font-size:12px;color:var(--pa-muted);text-transform:uppercase;letter-spacing:.05em">Signed</div>
      <img src="{{ $p->signature }}" alt="Signature" style="max-width:100%;height:90px;object-fit:contain">
      <div style="font-size:13px">{{ $p->signer_name }} · {{ $p->decided_at?->format('j M Y H:i') }}</div>
    </div>
  @endif
</div>
<style>
  @media (max-width:860px){.pa-crm-grid{grid-template-columns:1fr!important}}
  .crm-md h1,.crm-md h2,.crm-md h3{margin:18px 0 8px}.crm-md ul,.crm-md ol{padding-left:22px;margin:8px 0}.crm-md table{border-collapse:collapse;width:100%}.crm-md td,.crm-md th{border:1px solid #e5e2dc;padding:6px}
</style>
</x-layout>
