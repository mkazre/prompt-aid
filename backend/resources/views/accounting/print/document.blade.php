@extends('accounting.print.layout')
@php
    $m = fn ($v) => 'R '.number_format((float) $v, 2, '.', ' ');
    $isInvoice = $kind === 'invoice';
    $title = $isInvoice ? ($vat && ($company['vat_number'] ?? '') ? 'Tax invoice' : 'Invoice') : 'Bill';
    $statusColour = ['paid' => '#1F7A4C', 'partial' => '#B7791F', 'approved' => '#1F4E7A', 'draft' => '#6E6A62', 'void' => '#C8102E'][$doc->status] ?? '#6E6A62';
@endphp
@section('title', $title.' '.$doc->number)
@section('body')
<div class="sheet">
    <div class="head">
        <div>
            <div class="brand">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
            <div class="muted" style="white-space:pre-line">{{ $company['company_address'] }}</div>
            <div class="muted">
                @if ($company['company_email']){{ $company['company_email'] }}@endif
                @if ($company['company_phone']) · {{ $company['company_phone'] }}@endif
            </div>
            @if ($company['registration_number'])<div class="muted">Reg. no. {{ $company['registration_number'] }}</div>@endif
            @if ($company['vat_number'])<div class="muted">VAT no. {{ $company['vat_number'] }}</div>@endif
        </div>
        <div style="text-align:right">
            <h1>{{ $title }}</h1>
            <div><b>{{ $doc->number }}</b></div>
            <div class="badge" style="background:{{ $statusColour }}1a;color:{{ $statusColour }};margin-top:6px">{{ \App\Models\Accounting\Invoice::STATUSES[$doc->status] ?? $doc->status }}</div>
        </div>
    </div>

    <div class="grid2">
        <div class="box">
            <div class="muted" style="font-size:11px;text-transform:uppercase">{{ $isInvoice ? 'Bill to' : 'Supplier' }}</div>
            <div style="font-weight:700;font-size:15px">{{ $doc->contact->name }}</div>
            @if ($doc->contact->address)<div style="white-space:pre-line">{{ $doc->contact->address }}</div>@endif
            @if ($doc->contact->email)<div class="muted">{{ $doc->contact->email }}</div>@endif
            @if ($doc->contact->vat_number)<div class="muted">VAT no. {{ $doc->contact->vat_number }}</div>@endif
        </div>
        <div class="box">
            <table>
                <tr><td class="muted" style="border:0;padding:2px 0">Date</td><td class="r" style="border:0;padding:2px 0">{{ $doc->date->format('j M Y') }}</td></tr>
                <tr><td class="muted" style="border:0;padding:2px 0">Due</td><td class="r" style="border:0;padding:2px 0">{{ $doc->due_date->format('j M Y') }}</td></tr>
                @if ($doc->reference)<tr><td class="muted" style="border:0;padding:2px 0">Reference</td><td class="r" style="border:0;padding:2px 0">{{ $doc->reference }}</td></tr>@endif
                <tr><td class="muted" style="border:0;padding:2px 0">Balance due</td><td class="r" style="border:0;padding:2px 0;font-weight:700">{{ $m(in_array($doc->status, ['draft', 'void']) ? $doc->total : $doc->balanceDue()) }}</td></tr>
            </table>
        </div>
    </div>

    <table>
        <thead><tr><th>Description</th><th class="r">Qty</th><th class="r">Unit price</th>@if ($vat)<th class="r">VAT</th>@endif<th class="r">Amount</th></tr></thead>
        <tbody>
        @foreach ($doc->lines as $l)
            <tr>
                <td>{{ $l->description }}</td>
                <td class="r">{{ rtrim(rtrim(number_format($l->quantity, 2, '.', ''), '0'), '.') }}</td>
                <td class="r">{{ $m($l->unit_price) }}</td>
                @if ($vat)<td class="r">{{ $l->taxRate && $l->taxRate->rate > 0 ? rtrim(rtrim(number_format($l->taxRate->rate, 2), '0'), '.').'%' : '—' }}</td>@endif
                <td class="r">{{ $m($l->line_total) }}</td>
            </tr>
        @endforeach
        <tr><td colspan="{{ $vat ? 3 : 2 }}" style="border:0"></td><td class="r muted">Subtotal</td><td class="r">{{ $m($doc->subtotal) }}</td></tr>
        @if ($vat)<tr><td colspan="3" style="border:0"></td><td class="r muted">VAT</td><td class="r">{{ $m($doc->vat_total) }}</td></tr>@endif
        <tr class="tot"><td colspan="{{ $vat ? 3 : 2 }}" style="border:0"></td><td class="r">Total</td><td class="r">{{ $m($doc->total) }}</td></tr>
        @if ($doc->amount_paid > 0)
            <tr><td colspan="{{ $vat ? 3 : 2 }}" style="border:0"></td><td class="r muted">Paid</td><td class="r">{{ $m($doc->amount_paid) }}</td></tr>
            <tr><td colspan="{{ $vat ? 3 : 2 }}" style="border:0"></td><td class="r"><b>Balance due</b></td><td class="r"><b>{{ $m($doc->balanceDue()) }}</b></td></tr>
        @endif
        </tbody>
    </table>

    @if ($doc->notes)<div class="foot" style="color:#101012">{{ $doc->notes }}</div>@endif
    @if ($isInvoice)
        <div class="foot">
            @if ($company['bank_name'] || $company['bank_account_number'])
                <b>Banking details</b><br>
                {{ $company['bank_account_name'] ?: ($company['company_name'] ?: 'Prompt Aid') }} · {{ $company['bank_name'] }} · Acc {{ $company['bank_account_number'] }} · Branch {{ $company['bank_branch_code'] }}<br>
                Please use <b>{{ $doc->number }}</b> as your payment reference.<br>
            @endif
            {{ $company['footer'] }}
        </div>
    @endif
</div>
@endsection
