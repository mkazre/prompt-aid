@extends('accounting.print.layout')
@php
    $m = fn ($v) => 'R '.number_format((float) $v, 2, '.', ' ');
    $taxDoc = $vat && ($company['vat_number'] ?? '');
    $title = match ($kind) {
        'invoice' => $taxDoc ? 'Tax invoice' : 'Invoice',
        'bill' => 'Bill',
        'quote' => 'Quotation',
        'purchase_order' => 'Purchase order',
        'credit_note' => $taxDoc ? 'Tax credit note' : 'Credit note',
        'supplier_credit' => 'Supplier credit note',
        default => 'Document',
    };
    $toCustomer = in_array($kind, ['invoice', 'quote', 'credit_note'], true);
    $partyLabel = match ($kind) { 'invoice' => 'Bill to', 'quote' => 'Prepared for', 'credit_note' => 'Credit to', 'purchase_order' => 'Order from', default => 'Supplier' };
    $statuses = defined(get_class($doc).'::STATUSES') ? $doc::STATUSES : [];
    $statusColour = ['paid' => '#1F7A4C', 'applied' => '#1F7A4C', 'accepted' => '#1F7A4C', 'converted' => '#1F7A4C', 'partial' => '#B7791F', 'sent' => '#1F4E7A',
        'approved' => '#1F4E7A', 'open' => '#1F4E7A', 'draft' => '#6E6A62', 'declined' => '#C8102E', 'void' => '#C8102E'][$doc->status] ?? '#6E6A62';
    $hasDiscount = $doc->lines->contains(fn ($l) => (float) ($l->discount_percent ?? 0) > 0);
    $cols = 3 + ($hasDiscount ? 1 : 0) + ($vat ? 1 : 0);
    $row = 'border:0;padding:2px 0';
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
            <div class="badge" style="background:{{ $statusColour }}1a;color:{{ $statusColour }};margin-top:6px">{{ $statuses[$doc->status] ?? $doc->status }}</div>
        </div>
    </div>

    <div class="grid2">
        <div class="box">
            <div class="muted" style="font-size:11px;text-transform:uppercase">{{ $partyLabel }}</div>
            <div style="font-weight:700;font-size:15px">{{ $doc->contact->name }}</div>
            @if ($doc->contact->address)<div style="white-space:pre-line">{{ $doc->contact->address }}</div>@endif
            @if ($doc->contact->email)<div class="muted">{{ $doc->contact->email }}</div>@endif
            @if ($doc->contact->vat_number)<div class="muted">VAT no. {{ $doc->contact->vat_number }}</div>@endif
        </div>
        <div class="box">
            <table>
                <tr><td class="muted" style="{{ $row }}">Date</td><td class="r" style="{{ $row }}">{{ $doc->date->format('j M Y') }}</td></tr>
                @if (in_array($kind, ['invoice', 'bill']))
                    <tr><td class="muted" style="{{ $row }}">Due</td><td class="r" style="{{ $row }}">{{ $doc->due_date->format('j M Y') }}</td></tr>
                @elseif (in_array($kind, ['quote', 'purchase_order']) && $doc->expiry_date)
                    <tr><td class="muted" style="{{ $row }}">{{ $kind === 'quote' ? 'Valid until' : 'Deliver by' }}</td><td class="r" style="{{ $row }}">{{ $doc->expiry_date->format('j M Y') }}</td></tr>
                @endif
                @if ($doc->reference)<tr><td class="muted" style="{{ $row }}">{{ in_array($kind, ['credit_note', 'supplier_credit']) ? 'Against' : 'Reference' }}</td><td class="r" style="{{ $row }}">{{ $doc->reference }}</td></tr>@endif
                @if (in_array($kind, ['invoice', 'bill']))
                    <tr><td class="muted" style="{{ $row }}">Balance due</td><td class="r" style="{{ $row }};font-weight:700">{{ $m(in_array($doc->status, ['draft', 'void']) ? $doc->total : $doc->balanceDue()) }}</td></tr>
                @elseif (in_array($kind, ['credit_note', 'supplier_credit']) && ! in_array($doc->status, ['draft', 'void']))
                    <tr><td class="muted" style="{{ $row }}">Credit remaining</td><td class="r" style="{{ $row }};font-weight:700">{{ $m($doc->remaining()) }}</td></tr>
                @endif
            </table>
        </div>
    </div>

    @if (! empty($doc->title))<h3 style="margin:0 0 10px">{{ $doc->title }}</h3>@endif
    @if (in_array($kind, ['credit_note', 'supplier_credit']) && $doc->reason)<p style="margin:0 0 10px"><b>Reason:</b> {{ $doc->reason }}</p>@endif

    <table>
        <thead><tr><th>Description</th><th class="r">Qty</th><th class="r">Unit price</th>@if ($hasDiscount)<th class="r">Discount</th>@endif @if ($vat)<th class="r">VAT</th>@endif<th class="r">Amount</th></tr></thead>
        <tbody>
        @foreach ($doc->lines as $l)
            <tr>
                <td>{{ $l->description }}</td>
                <td class="r">{{ rtrim(rtrim(number_format($l->quantity, 2, '.', ''), '0'), '.') }}</td>
                <td class="r">{{ $m($l->unit_price) }}</td>
                @if ($hasDiscount)<td class="r">{{ (float) ($l->discount_percent ?? 0) > 0 ? rtrim(rtrim(number_format($l->discount_percent, 2), '0'), '.').'%' : '—' }}</td>@endif
                @if ($vat)<td class="r">{{ $l->taxRate && $l->taxRate->rate > 0 ? rtrim(rtrim(number_format($l->taxRate->rate, 2), '0'), '.').'%' : '—' }}</td>@endif
                <td class="r">{{ $m($l->line_total) }}</td>
            </tr>
        @endforeach
        <tr><td colspan="{{ $cols - 1 }}" style="border:0"></td><td class="r muted">Subtotal</td><td class="r">{{ $m($doc->subtotal) }}</td></tr>
        @if ($vat)<tr><td colspan="{{ $cols - 1 }}" style="border:0"></td><td class="r muted">VAT</td><td class="r">{{ $m($doc->vat_total) }}</td></tr>@endif
        <tr class="tot"><td colspan="{{ $cols - 1 }}" style="border:0"></td><td class="r">Total</td><td class="r">{{ $m($doc->total) }}</td></tr>
        @if (in_array($kind, ['invoice', 'bill']) && ($doc->amount_paid > 0 || $doc->amount_credited > 0))
            @if ($doc->amount_paid > 0)<tr><td colspan="{{ $cols - 1 }}" style="border:0"></td><td class="r muted">Paid</td><td class="r">{{ $m($doc->amount_paid) }}</td></tr>@endif
            @if ($doc->amount_credited > 0)<tr><td colspan="{{ $cols - 1 }}" style="border:0"></td><td class="r muted">Credited</td><td class="r">{{ $m($doc->amount_credited) }}</td></tr>@endif
            <tr><td colspan="{{ $cols - 1 }}" style="border:0"></td><td class="r"><b>Balance due</b></td><td class="r"><b>{{ $m($doc->balanceDue()) }}</b></td></tr>
        @endif
        </tbody>
    </table>

    @if ($doc->notes)<div class="foot" style="color:#101012">{{ $doc->notes }}</div>@endif
    @if (! empty($doc->terms))<div class="foot"><b>Terms &amp; conditions</b><br>{{ $doc->terms }}</div>@endif
    @if ($kind === 'invoice' || $kind === 'quote')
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
