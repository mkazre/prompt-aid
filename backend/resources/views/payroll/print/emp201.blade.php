@extends('accounting.print.layout')
@php $m = fn ($v) => 'R '.number_format((float) $v, 2, '.', ' '); $s = $company['settings']; @endphp
@section('title', 'EMP201 '.$e['label'])
@section('body')
<div class="sheet">
    <div class="head">
        <div>
            <div class="brand">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
            <div class="muted">PAYE {{ $s->paye_reference ?: '—' }} · SDL {{ $s->sdl_reference ?: '—' }} · UIF {{ $s->uif_reference ?: '—' }}</div>
        </div>
        <div style="text-align:right">
            <h1>EMP201</h1>
            <div><b>{{ $e['label'] }}</b></div>
            <div class="muted">Due {{ \Carbon\Carbon::parse($e['due_date'])->format('j M Y') }}</div>
        </div>
    </div>
    <table>
        <tr><td>PAYE</td><td class="r">{{ $m($e['paye']) }}</td></tr>
        <tr><td>Less: Employment Tax Incentive used</td><td class="r">({{ $m($e['eti_utilised']) }})</td></tr>
        <tr><td>SDL</td><td class="r">{{ $m($e['sdl']) }}</td></tr>
        <tr><td>UIF (employee + employer)</td><td class="r">{{ $m($e['uif']) }}</td></tr>
        <tr class="tot"><td>Total payable to SARS</td><td class="r">{{ $m($e['total']) }}</td></tr>
    </table>
    <h3 style="margin:20px 0 8px">Employment Tax Incentive</h3>
    <table>
        <tr><td>Brought forward (this reconciliation period)</td><td class="r">{{ $m($e['eti_brought_forward']) }}</td></tr>
        <tr><td>Calculated this month</td><td class="r">{{ $m($e['eti_calculated']) }}</td></tr>
        <tr><td>Used against PAYE</td><td class="r">{{ $m($e['eti_utilised']) }}</td></tr>
        <tr class="tot"><td>Carried forward</td><td class="r">{{ $m($e['eti_carried_forward']) }}</td></tr>
    </table>
    @if ($e['eti_employees'])
        <table style="margin-top:12px">
            <thead><tr><th>Qualifying employee</th><th>Note</th><th class="r">ETI</th></tr></thead>
            @foreach ($e['eti_employees'] as $x)<tr><td>{{ $x['name'] }}</td><td class="muted">{{ $x['note'] }}</td><td class="r">{{ $m($x['eti']) }}</td></tr>@endforeach
        </table>
    @endif
    <div class="foot">{{ $e['employees'] }} employees paid in {{ $e['label'] }}. Submit on SARS eFiling and pay using the payment reference number (PRN) eFiling gives you.@if ($e['paid_entry']) Payment recorded in the books on {{ \Carbon\Carbon::parse($e['paid_on'])->format('j M Y') }} ({{ $e['paid_entry'] }}).@endif</div>
</div>
@endsection
