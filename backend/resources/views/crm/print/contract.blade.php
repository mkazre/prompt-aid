@extends('accounting.print.layout')
@section('title', 'Contract '.$c->number)
@section('body')
<div class="sheet">
    <div class="head">
        <div>
            <div class="brand">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
            <div class="muted" style="white-space:pre-line">{{ $company['company_address'] }}</div>
        </div>
        <div style="text-align:right">
            <h1>Contract</h1>
            <div><b>{{ $c->number }}</b></div>
            <div class="muted">{{ \App\Models\Crm\Contract::STATES[$c->state()] ?? $c->status }}</div>
        </div>
    </div>
    <div class="crm-md" style="font-size:13.5px;line-height:1.6">{!! $html !!}</div>
    <div class="grid2" style="margin-top:28px">
        <div class="box">
            <div class="muted" style="font-size:11px;text-transform:uppercase">For {{ $c->customer?->name }}</div>
            @if ($c->signature)<img src="{{ $c->signature }}" alt="" style="max-width:100%;height:70px;object-fit:contain">@else<div style="height:70px;border-bottom:1px solid #999"></div>@endif
            <div>{{ $c->signer_name ?: 'Name:' }}{{ $c->signer_title ? ', '.$c->signer_title : '' }}</div>
            <div class="muted">{{ $c->signed_at ? 'Signed electronically '.$c->signed_at->format('j M Y H:i').($c->signer_ip ? ' · IP '.$c->signer_ip : '') : 'Date:' }}</div>
        </div>
        <div class="box">
            <div class="muted" style="font-size:11px;text-transform:uppercase">For {{ $company['company_name'] ?: 'Prompt Aid' }}</div>
            <div style="height:70px;display:flex;align-items:flex-end;font-size:22px;font-style:italic">{{ $c->countersigner?->name }}</div>
            <div>{{ $c->countersigner?->name ?: 'Name:' }}</div>
            <div class="muted">{{ $c->countersigned_at ? 'Countersigned '.$c->countersigned_at->format('j M Y') : 'Date:' }}</div>
        </div>
    </div>
    @if ($c->content_hash)<div class="foot" style="word-break:break-all">SHA-256 of the signed text: {{ $c->content_hash }}</div>@endif
</div>
<style>.crm-md h1{font-size:18px}.crm-md h2{font-size:15px}.crm-md h3{font-size:14px}.crm-md p{margin:0 0 8px}.crm-md ul,.crm-md ol{padding-left:20px}</style>
@endsection
