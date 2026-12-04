@extends('accounting.print.layout')
@php $m = fn ($v) => 'R '.number_format((float) $v, 2, '.', ' '); $e = $d['employee']; $s = $company['settings']; @endphp
@section('title', 'UI-19 — '.$e->name)
@section('body')
<div class="sheet">
    <div class="head">
        <div>
            <div class="brand">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
            <div class="muted" style="white-space:pre-line">{{ $company['company_address'] }}</div>
        </div>
        <div style="text-align:right">
            <h1>UI-19</h1>
            <div class="muted">Declaration of information on commencement / termination of service</div>
            <div class="muted">Unemployment Insurance Fund</div>
        </div>
    </div>
    <div class="grid2">
        <div class="box">
            <div class="muted" style="font-size:11px;text-transform:uppercase">Employer</div>
            <div style="font-weight:700">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
            <div>UIF reference: <b>{{ $s->uif_reference ?: '—' }}</b></div>
            @if ($s->uif_employer_number)<div>Employer (DEL) number: <b>{{ $s->uif_employer_number }}</b></div>@endif
            <div>PAYE reference: {{ $s->paye_reference ?: '—' }}</div>
            @if ($company['company_phone'])<div class="muted">{{ $company['company_phone'] }} · {{ $company['company_email'] }}</div>@endif
        </div>
        <div class="box">
            <div class="muted" style="font-size:11px;text-transform:uppercase">Employee</div>
            <div style="font-weight:700">{{ $e->last_name ?: $e->name }}, {{ $e->first_name }}</div>
            <div>ID number: <b>{{ $e->id_number ?: '—' }}</b>@if ($e->passport_number) · Passport {{ $e->passport_number }}@endif</div>
            <div>Date of birth: {{ $e->date_of_birth?->format('j M Y') ?? '—' }}</div>
            <div>Employee no. {{ $e->employee_number ?: '—' }} · Tax no. {{ $e->tax_number ?: '—' }}</div>
        </div>
    </div>
    <table>
        <tr><td class="muted" style="width:45%">Date employed</td><td><b>{{ $e->start_date?->format('j M Y') ?? '—' }}</b></td></tr>
        <tr><td class="muted">Date terminated</td><td><b>{{ $e->end_date?->format('j M Y') ?? '—' }}</b></td></tr>
        <tr><td class="muted">Reason for termination</td><td><b>{{ $e->termination_reason ? $e->termination_reason.' — '.$d['reason'] : '—' }}</b></td></tr>
        <tr><td class="muted">Contributor / non-contributor</td><td>{{ $e->uif_exempt ? 'Non-contributor'.($e->uif_exempt_reason ? ' ('.$e->uif_exempt_reason.')' : '') : 'Contributor' }}</td></tr>
        <tr><td class="muted">Normal hours worked per week</td><td>{{ rtrim(rtrim(number_format((float) $e->hours_per_day * (float) $e->days_per_week, 2), '0'), '.') }}</td></tr>
    </table>
    <h3 style="margin:20px 0 8px">Remuneration — last 13 months</h3>
    <table>
        <thead><tr><th>Month</th><th class="r">Gross remuneration</th><th class="r">UIF remuneration</th><th class="r">Hours worked</th></tr></thead>
        @forelse ($d['months'] as $row)
            <tr><td>{{ $row['month'] }}</td><td class="r">{{ $m($row['gross']) }}</td><td class="r">{{ $m($row['remuneration']) }}</td><td class="r">{{ $row['hours'] ?: '—' }}</td></tr>
        @empty
            <tr><td colspan="4" class="muted">No finalised payroll in the last 13 months.</td></tr>
        @endforelse
    </table>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:48px">
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">Signature of employer / authorised person</div>
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">Date</div>
    </div>
    <div class="foot">Submit with the monthly UIF declaration on uFiling (or to the Department of Employment and Labour) and give the employee a copy for their UIF claim.</div>
</div>
@endsection
