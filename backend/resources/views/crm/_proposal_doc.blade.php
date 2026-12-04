{{-- The body of a proposal: introduction, price table and terms. Used on the customer page and the print view. --}}
@php
    $mny = fn ($v) => \App\Services\Crm\Crm::money($v);
    $hasDisc = $p->lines->contains(fn ($l) => (float) $l->discount_percent > 0);
    $cellTh = 'text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#6E6A62;border-bottom:1px solid #ddd;padding:8px 6px';
    $cellTd = 'padding:8px 6px;border-bottom:1px solid #eee;vertical-align:top';
    $num = 'text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap';
@endphp
@if (trim((string) $p->content) !== '')
    <div class="crm-md" style="font-size:15px;line-height:1.6;margin-bottom:24px">{!! \App\Services\Crm\Crm::markdown($p->content) !!}</div>
@endif
<h3 style="font-size:17px;margin:0 0 10px">Pricing</h3>
<div style="overflow-x:auto">
<table style="width:100%;border-collapse:collapse;font-size:14px">
    <thead><tr>
        <th style="{{ $cellTh }}">Item</th>
        <th style="{{ $cellTh }};{{ $num }}">Qty</th>
        <th style="{{ $cellTh }};{{ $num }}">Price</th>
        @if ($hasDisc)<th style="{{ $cellTh }};{{ $num }}">Discount</th>@endif
        @if ($vat)<th style="{{ $cellTh }};{{ $num }}">VAT</th>@endif
        <th style="{{ $cellTh }};{{ $num }}">Amount</th>
    </tr></thead>
    <tbody>
    @foreach ($p->lines as $l)
        <tr>
            <td style="{{ $cellTd }}">{{ $l->description }}</td>
            <td style="{{ $cellTd }};{{ $num }}">{{ rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.') }}</td>
            <td style="{{ $cellTd }};{{ $num }}">{{ $mny($l->unit_price) }}</td>
            @if ($hasDisc)<td style="{{ $cellTd }};{{ $num }}">{{ (float) $l->discount_percent > 0 ? rtrim(rtrim(number_format((float) $l->discount_percent, 2), '0'), '.').'%' : '' }}</td>@endif
            @if ($vat)<td style="{{ $cellTd }};{{ $num }}">{{ $mny($l->vat_amount ?? 0) }}</td>@endif
            <td style="{{ $cellTd }};{{ $num }}">{{ $mny($l->line_total) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
<table style="width:100%;max-width:320px;margin:12px 0 0 auto;border-collapse:collapse;font-size:14px">
    @if ($vat)
        <tr><td style="padding:3px 6px">Subtotal (excl. VAT)</td><td style="padding:3px 6px;{{ $num }}">{{ $mny($p->subtotal) }}</td></tr>
        <tr><td style="padding:3px 6px">VAT</td><td style="padding:3px 6px;{{ $num }}">{{ $mny($p->vat_total) }}</td></tr>
    @endif
    <tr><td style="padding:8px 6px;font-weight:800;border-top:2px solid #101012">Total</td><td style="padding:8px 6px;font-weight:800;border-top:2px solid #101012;{{ $num }}">{{ $mny($p->total) }}</td></tr>
</table>
@if (trim((string) $p->terms) !== '')
    <h3 style="font-size:15px;margin:24px 0 6px">Terms</h3>
    <div style="white-space:pre-line;font-size:13px;color:#4A463F">{{ $p->terms }}</div>
@endif
