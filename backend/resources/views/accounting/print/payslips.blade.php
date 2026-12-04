@extends('accounting.print.layout')
@php $m = fn ($v) => 'R '.number_format((float) $v, 2, '.', ' '); @endphp
@section('title', 'Payslip')
@section('body')
@foreach ($slips as $p)
    @php
        $run = $p->run;
        $e = $p->employee;
        $w = $p->workings ?? [];
        $deductions = $p->paye + $p->uif_employee + $p->retirement + $p->other_deductions;
    @endphp
    <div class="sheet">
        <div class="head">
            <div>
                <div class="brand">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
                <div class="muted" style="white-space:pre-line">{{ $company['company_address'] }}</div>
            </div>
            <div style="text-align:right">
                <h1>Payslip</h1>
                <div><b>{{ \Carbon\Carbon::parse($run->period.'-01')->format('F Y') }}</b></div>
                <div class="muted">Paid {{ $run->pay_date->format('j M Y') }}</div>
            </div>
        </div>
        <div class="grid2">
            <div class="box">
                <div style="font-weight:700;font-size:15px">{{ $e?->name }}</div>
                @if ($e?->job_title)<div>{{ $e->job_title }}</div>@endif
                @if ($e?->employee_number)<div class="muted">Employee no. {{ $e->employee_number }}</div>@endif
                @if ($e?->tax_number)<div class="muted">Tax no. {{ $e->tax_number }}</div>@endif
            </div>
            <div class="box">
                @if ($e?->bank_name)<div class="muted">Paid into {{ $e->bank_name }} @if ($e->bank_account_number) ···{{ substr((string) $e->bank_account_number, -4) }}@endif</div>@endif
                <div style="font-size:12px" class="muted">Tax year {{ $w['tax_year'] ?? $run->taxTable?->label }}</div>
                <div style="font-size:20px;font-weight:900;margin-top:6px">Net pay {{ $m($p->net) }}</div>
            </div>
        </div>
        <div class="grid2">
            <div>
                <table>
                    <thead><tr><th>Earnings</th><th class="r">Amount</th></tr></thead>
                    <tr><td>Basic salary</td><td class="r">{{ $m($p->basic_salary) }}</td></tr>
                    @if ($p->allowances > 0)<tr><td>Taxable allowances</td><td class="r">{{ $m($p->allowances) }}</td></tr>@endif
                    <tr class="tot"><td>Gross pay</td><td class="r">{{ $m($p->gross) }}</td></tr>
                </table>
            </div>
            <div>
                <table>
                    <thead><tr><th>Deductions</th><th class="r">Amount</th></tr></thead>
                    <tr><td>PAYE</td><td class="r">{{ $m($p->paye) }}</td></tr>
                    <tr><td>UIF</td><td class="r">{{ $m($p->uif_employee) }}</td></tr>
                    @if ($p->retirement > 0)<tr><td>Pension / RA</td><td class="r">{{ $m($p->retirement) }}</td></tr>@endif
                    @if ($p->other_deductions > 0)<tr><td>Other deductions</td><td class="r">{{ $m($p->other_deductions) }}</td></tr>@endif
                    <tr class="tot"><td>Total deductions</td><td class="r">{{ $m($deductions) }}</td></tr>
                </table>
            </div>
        </div>
        <table style="margin-top:8px">
            <thead><tr><th>Employer contributions</th><th class="r">Amount</th></tr></thead>
            <tr><td>UIF (employer)</td><td class="r">{{ $m($p->uif_employer) }}</td></tr>
            <tr><td>SDL</td><td class="r">{{ $m($p->sdl) }}</td></tr>
        </table>
        <div class="foot">
            PAYE workings: annual taxable income {{ $m($w['annual_taxable_income'] ?? 0) }} · tax before rebates {{ $m($w['tax_before_rebates'] ?? 0) }}
            · rebates {{ $m($w['rebates'] ?? 0) }} · medical credits {{ $m(($w['medical_credits_monthly'] ?? 0) * 12) }} per year · annual PAYE {{ $m($w['annual_paye'] ?? 0) }}.
        </div>
    </div>
@endforeach
@endsection
