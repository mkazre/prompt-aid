@extends('accounting.print.layout')
@section('title', 'Proposal '.$p->number)
@section('body')
<div class="sheet">
    <div class="head">
        <div>
            <div class="brand">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
            <div class="muted" style="white-space:pre-line">{{ $company['company_address'] }}</div>
            <div class="muted">{{ collect([$company['company_email'] ?? '', $company['company_phone'] ?? '', ($company['vat_number'] ?? '') ? 'VAT '.$company['vat_number'] : ''])->filter()->implode(' · ') }}</div>
        </div>
        <div style="text-align:right">
            <h1>Proposal</h1>
            <div><b>{{ $p->number }}</b></div>
            <div class="muted">{{ $p->date?->format('j F Y') }}</div>
            @if ($p->valid_until)<div class="muted">Valid until {{ $p->valid_until->format('j F Y') }}</div>@endif
            <div class="badge" style="margin-top:6px;background:#eee">{{ \App\Models\Crm\Proposal::STATUSES[$p->status] ?? $p->status }}</div>
        </div>
    </div>
    <div class="box" style="margin-bottom:20px">
        <div class="muted" style="font-size:11px;text-transform:uppercase;letter-spacing:.05em">Prepared for</div>
        <div style="font-weight:700;font-size:15px">{{ $p->recipientName() }}</div>
        @if ($p->to_name)<div>Attention: {{ $p->to_name }}</div>@endif
        @if ($p->to_email)<div class="muted">{{ $p->to_email }}</div>@endif
    </div>
    <h2 style="font-size:18px;margin:0 0 14px">{{ $p->subject }}</h2>
    @include('crm._proposal_doc', ['p' => $p, 'vat' => $vat])
    @if ($p->status === 'accepted' && $p->signer_name)
        <div class="box" style="margin-top:24px;max-width:360px">
            <div class="muted" style="font-size:11px;text-transform:uppercase">Accepted</div>
            @if ($p->signature)<img src="{{ $p->signature }}" alt="" style="max-width:100%;height:70px;object-fit:contain">@endif
            <div>{{ $p->signer_name }} · {{ $p->decided_at?->format('j M Y H:i') }}{{ $p->signer_ip ? ' · IP '.$p->signer_ip : '' }}</div>
        </div>
    @endif
</div>
@endsection
