<x-layout title="Contract {{ $c->number }} · {{ $company['company_name'] ?: 'Prompt Aid' }}">
@push('meta')<meta name="robots" content="noindex, nofollow">@endpush
@php
    $done = session('done');
    $open = $c->status === 'sent';
@endphp
<section class="pa-dark">
  <div class="pa-container" style="padding-top:48px;padding-bottom:48px;max-width:960px">
    <div class="pa-row" style="margin-bottom:14px"><span class="pa-tick"></span><span class="pa-eyebrow" style="color:var(--pa-beacon)">Contract {{ $c->number }}</span></div>
    <h1 style="font-size:40px;margin-bottom:12px">{{ $c->subject }}</h1>
    <p style="font-size:15px;color:#B8B3A8;margin:0">
      Between {{ $company['company_name'] ?: 'Prompt Aid' }} and {{ $c->customer?->name }} · from {{ $c->start_date?->format('j F Y') }}{{ $c->end_date ? ' to '.$c->end_date->format('j F Y') : '' }}
    </p>
  </div>
</section>
<div class="pa-container" style="padding-top:32px;padding-bottom:80px;max-width:960px">
  @if ($preview)
    <div class="pa-note" style="margin-bottom:18px">Staff preview: you cannot sign from here. Placeholders are filled in as the customer will see them.</div>
  @endif
  @if ($c->signed_at)
    <div class="pa-note" style="margin-bottom:18px;border-color:var(--pa-go);color:var(--pa-go)">
      <b>{{ $done === 'signed' ? 'Thank you, the contract is signed.' : 'Signed.' }}</b> Signed by {{ $c->signer_name }}{{ $c->signer_title ? ' ('.$c->signer_title.')' : '' }} on {{ $c->signed_at->format('j F Y \a\t H:i') }}.
      @if ($c->countersigned_at) Countersigned for {{ $company['company_name'] ?: 'Prompt Aid' }} on {{ $c->countersigned_at->format('j F Y') }}. @else We will countersign it and send you a copy. @endif
      Keep this link: you can open or print the contract here at any time.
    </div>
  @elseif ($c->status === 'terminated')
    <div class="pa-note" style="margin-bottom:18px">This contract was ended on {{ $c->terminated_on?->format('j F Y') }}.</div>
  @endif
  @if ($errors->any())
    <div class="pa-note" style="margin-bottom:18px;border-color:var(--pa-signal);color:var(--pa-signal)">{{ $errors->first() }}</div>
  @endif

  <div class="pa-pop crm-md" style="padding:36px;font-size:15px;line-height:1.65">{!! $html !!}</div>
  @if ($c->content_hash)
    <p style="font-size:11px;color:var(--pa-muted);margin-top:8px;word-break:break-all">Document fingerprint (SHA-256) of the signed text: {{ $c->content_hash }}</p>
  @endif

  @if ($c->signed_at && $c->signature)
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;margin-top:20px">
      <div class="pa-pop" style="padding:18px">
        <div style="font-size:12px;color:var(--pa-muted);text-transform:uppercase;letter-spacing:.05em">For {{ $c->customer?->name }}</div>
        <img src="{{ $c->signature }}" alt="Signature" style="max-width:100%;height:90px;object-fit:contain">
        <div style="font-size:13px">{{ $c->signer_name }}{{ $c->signer_title ? ', '.$c->signer_title : '' }} · {{ $c->signed_at->format('j M Y H:i') }}</div>
      </div>
      @if ($c->countersigned_at)
        <div class="pa-pop" style="padding:18px">
          <div style="font-size:12px;color:var(--pa-muted);text-transform:uppercase;letter-spacing:.05em">For {{ $company['company_name'] ?: 'Prompt Aid' }}</div>
          <div style="height:90px;display:flex;align-items:center;font-family:'Brush Script MT',cursive;font-size:30px">{{ $c->countersigner?->name }}</div>
          <div style="font-size:13px">{{ $c->countersigner?->name }} · {{ $c->countersigned_at->format('j M Y') }}</div>
        </div>
      @endif
    </div>
  @endif

  @if ($open && ! $preview)
    <form method="POST" action="{{ route('crm.contract.sign', $c->token) }}" class="pa-pop" style="padding:26px;margin-top:28px;max-width:640px">
      @csrf
      <h2 style="font-size:22px;margin-bottom:14px">Sign the contract</h2>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div class="pa-formrow"><label class="pa-label">Your full name</label><input class="pa-field" name="name" required maxlength="120" value="{{ old('name') }}"></div>
        <div class="pa-formrow"><label class="pa-label">Your position</label><input class="pa-field" name="title" maxlength="120" value="{{ old('title') }}" placeholder="e.g. Practice manager"></div>
      </div>
      <div class="pa-formrow"><label class="pa-label">Email (we send you a copy)</label><input class="pa-field" type="email" name="email" maxlength="190" value="{{ old('email', $c->signer_email) }}"></div>
      @include('crm.public._signature')
      <label class="pa-check"><input type="checkbox" name="agree" value="1" required style="margin-right:6px">I have read this contract, I am authorised to sign it on behalf of {{ $c->customer?->name }}, and I agree that my typed name and drawn signature are my electronic signature.</label>
      <button type="submit" class="pa-btn pa-btn-block pa-btn-lg" style="margin-top:16px">Sign contract</button>
    </form>
  @endif
  <p style="margin-top:20px"><a href="#" onclick="window.print();return false" style="font-size:14px">Print or save as PDF</a></p>
</div>
<style>
  .crm-md h1{font-size:24px}.crm-md h1,.crm-md h2,.crm-md h3{margin:18px 0 8px}.crm-md ul,.crm-md ol{padding-left:22px;margin:8px 0}.crm-md p{margin:0 0 10px}
  .crm-md table{border-collapse:collapse;width:100%}.crm-md td,.crm-md th{border:1px solid #e5e2dc;padding:6px}
  @media print{header,footer,nav,form,.pa-dark{display:none!important}}
</style>
</x-layout>
