@extends('accounting.print.layout')
@php
    $m = fn ($v) => number_format((float) $v, 2, '.', ' ');
    $s = $company['settings'];
    $labels = ['3601' => 'Income (taxable)', '3605' => 'Annual payment (bonus, leave pay)', '3606' => 'Commission', '3701' => 'Travel allowance',
        '3702' => 'Reimbursive travel', '3704' => 'Subsistence allowance', '3713' => 'Other allowances', '3801' => 'General fringe benefits',
        '3802' => 'Use of motor vehicle', '3806' => 'Low-interest loan', '3810' => 'Medical aid paid by employer', '3817' => 'Employer retirement fund contributions',
        '3901' => 'Gratuities / severance', '3696' => 'Gross non-taxable income', '3697' => 'Gross retirement funding income', '3698' => 'Gross non-retirement funding income',
        '3699' => 'Gross employment income (taxable)', '4001' => 'Pension fund contributions', '4003' => 'Provident fund contributions', '4005' => 'Medical scheme contributions',
        '4006' => 'Retirement annuity contributions', '4116' => 'Medical scheme fees tax credit', '4472' => 'Employer pension fund contributions',
        '4473' => 'Employer provident fund contributions', '4474' => 'Employer medical scheme contributions', '4102' => 'PAYE', '4141' => 'UIF contributions',
        '4142' => 'SDL contributions', '4149' => 'Total tax, SDL and UIF'];
@endphp
@section('title', 'Tax certificates '.$year)
@section('body')
@foreach ($certs as $c)
    @php $e = $c['employee']; @endphp
    <div class="sheet">
        <div class="head">
            <div>
                <div class="brand">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
                <div class="muted">PAYE reference {{ $s->paye_reference ?: '—' }}@if ($s->sdl_reference) · SDL {{ $s->sdl_reference }}@endif @if ($s->uif_reference) · UIF {{ $s->uif_reference }}@endif</div>
                <div class="muted" style="white-space:pre-line">{{ $company['company_address'] }}</div>
            </div>
            <div style="text-align:right">
                <h1>{{ $c['type'] }}</h1>
                <div class="muted">Employee tax certificate · year of assessment {{ $c['year'] }}@if ($interim) · interim @endif</div>
                <div style="font-size:12px;margin-top:4px">Certificate no. <b>{{ $c['number'] }}</b></div>
            </div>
        </div>
        <div class="grid2">
            <div class="box">
                <div style="font-weight:700;font-size:15px">{{ $e->last_name ?: $e->name }}, {{ $e->first_name }} ({{ $e->initials }})</div>
                <div>ID {{ $e->id_number ?: '—' }}@if ($e->passport_number) · Passport {{ $e->passport_number }} {{ $e->passport_country }}@endif</div>
                <div>Date of birth {{ $e->date_of_birth?->format('Y-m-d') ?? '—' }} · Tax no. <b>{{ $e->tax_number ?: '—' }}</b></div>
                <div class="muted">Employee no. {{ $e->employee_number }}</div>
            </div>
            <div class="box">
                <div>Period employed: <b>{{ \Carbon\Carbon::parse($c['period_from'])->format('Y-m-d') }}</b> to <b>{{ \Carbon\Carbon::parse($c['period_to'])->format('Y-m-d') }}</b></div>
                <div>Pay periods in year: {{ $c['periods_in_year'] }} · worked: {{ $c['periods_worked'] }}</div>
                @if ($c['reason'])<div>Reason no tax deducted: <b>{{ $c['reason'] }}</b> {{ $c['reason'] === '02' ? '(earnings below the tax threshold)' : '(non-taxable earnings)' }}</div>@endif
            </div>
        </div>
        <table>
            <thead><tr><th style="width:70px">Code</th><th>Description</th><th class="r">Amount (R)</th></tr></thead>
            @foreach ($c['codes'] as $code => $amount)
                <tr @if (in_array((string) $code, ['3699', '4149'], true)) class="tot" @endif><td>{{ $code }}</td><td>{{ $labels[$code] ?? '' }}</td><td class="r">{{ (int) $code < 4000 ? number_format(round($amount), 0, '.', ' ') : $m($amount) }}</td></tr>
            @endforeach
        </table>
        <div class="foot">Issued from the payroll records. The submitted EMP501 reconciliation on e@syFile / eFiling is the official record.</div>
    </div>
@endforeach
@endsection
