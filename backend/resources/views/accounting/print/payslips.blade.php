@extends('accounting.print.layout')
@php $m = fn ($v) => 'R '.number_format((float) $v, 2, '.', ' '); @endphp
@section('title', 'Payslip')
@section('body')
@foreach ($slips as $p)
    @php
        $run = $p->run;
        $e = $p->employee;
        $w = $p->workings ?? [];
        $earn = $p->lines->whereIn('category', ['earning', 'allowance']);
        $ded = $p->lines->where('category', 'deduction');
        $fringe = $p->lines->where('category', 'fringe_benefit');
        $co = $p->lines->where('category', 'company_contribution');
        // Payslips from before the pay-item lines existed
        if ($earn->isEmpty()) {
            $earn = collect([(object) ['name' => 'Basic salary', 'amount' => $p->basic_salary, 'quantity' => null]])
                ->when($p->allowances > 0, fn ($c) => $c->push((object) ['name' => 'Taxable allowances', 'amount' => $p->allowances, 'quantity' => null]));
        }
        $totalDed = $p->total_deductions ?: ($p->paye + $p->uif_employee + $p->retirement + $p->other_deductions);
        $ytd = $p->ytd ?? [];
    @endphp
    <div class="sheet">
        <div class="head">
            <div>
                <div class="brand">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
                <div class="muted" style="white-space:pre-line">{{ $company['company_address'] }}</div>
            </div>
            <div style="text-align:right">
                <h1>Payslip</h1>
                <div><b>{{ $run->label() }}</b></div>
                <div class="muted">Paid {{ $run->pay_date->format('j M Y') }}@if ($p->is_final) · <b style="color:#C8102E">Final pay</b>@endif</div>
                @if ($run->status !== 'finalised')<div class="badge" style="background:#B7791F1a;color:#B7791F;margin-top:6px">Draft</div>@endif
            </div>
        </div>
        <div class="grid2">
            <div class="box">
                <div style="font-weight:700;font-size:15px">{{ $e?->name }}</div>
                <div>{{ $e?->job_title ?: $e?->position?->title }}@if ($e?->department) · {{ $e->department->name }}@endif</div>
                <div class="muted">Employee no. {{ $e?->employee_number ?? '—' }}@if ($e?->tax_number) · Tax no. {{ $e->tax_number }}@endif</div>
                @if ($e?->start_date)<div class="muted">Employed since {{ $e->start_date->format('j M Y') }}</div>@endif
            </div>
            <div class="box">
                <div class="muted">Tax year {{ $run->tax_year ?? ($w['tax_year'] ?? '') }} · {{ ucfirst($run->frequency ?? 'monthly') }}</div>
                @if ($e?->bank_name)<div class="muted">Paid into {{ $e->bank_name }} @if ($e->bank_account_number) ···{{ substr((string) $e->bank_account_number, -4) }}@endif</div>@endif
                @if ($p->hours_worked !== null)<div class="muted">Hours worked {{ rtrim(rtrim(number_format($p->hours_worked, 2), '0'), '.') }}</div>@endif
                <div style="font-size:22px;font-weight:900;margin-top:6px;color:#D0211C">Net pay {{ $m($p->net) }}</div>
            </div>
        </div>
        <div class="grid2">
            <div>
                <table>
                    <thead><tr><th>Earnings</th><th class="r">Amount</th></tr></thead>
                    @foreach ($earn as $l)<tr><td>{{ $l->name }}</td><td class="r">{{ $m($l->amount) }}</td></tr>@endforeach
                    <tr class="tot"><td>Total earnings</td><td class="r">{{ $m($p->gross) }}</td></tr>
                </table>
            </div>
            <div>
                <table>
                    <thead><tr><th>Deductions</th><th class="r">Amount</th></tr></thead>
                    <tr><td>PAYE (income tax)</td><td class="r">{{ $m($p->paye) }}</td></tr>
                    <tr><td>UIF</td><td class="r">{{ $m($p->uif_employee) }}</td></tr>
                    @forelse ($ded as $l)
                        <tr><td>{{ $l->name }}</td><td class="r">{{ $m($l->amount) }}</td></tr>
                    @empty
                        @if ($p->retirement > 0)<tr><td>Pension / RA</td><td class="r">{{ $m($p->retirement) }}</td></tr>@endif
                        @if ($p->other_deductions > 0)<tr><td>Other deductions</td><td class="r">{{ $m($p->other_deductions) }}</td></tr>@endif
                    @endforelse
                    <tr class="tot"><td>Total deductions</td><td class="r">{{ $m($totalDed) }}</td></tr>
                </table>
            </div>
        </div>
        <div class="grid2">
            <div>
                @if ($fringe->isNotEmpty())
                <table>
                    <thead><tr><th>Fringe benefits (taxable, not paid in cash)</th><th class="r">Amount</th></tr></thead>
                    @foreach ($fringe as $l)<tr><td>{{ $l->name }}</td><td class="r">{{ $m($l->amount) }}</td></tr>@endforeach
                </table>
                @endif
            </div>
            <div>
                <table>
                    <thead><tr><th>Company contributions</th><th class="r">Amount</th></tr></thead>
                    <tr><td>UIF (employer)</td><td class="r">{{ $m($p->uif_employer) }}</td></tr>
                    @if ($p->sdl > 0)<tr><td>SDL</td><td class="r">{{ $m($p->sdl) }}</td></tr>@endif
                    @foreach ($co as $l)<tr><td>{{ $l->name }}</td><td class="r">{{ $m($l->amount) }}</td></tr>@endforeach
                </table>
            </div>
        </div>
        @if ($ytd)
            <table style="margin-top:4px">
                <thead><tr><th>Year to date</th><th class="r">Gross</th><th class="r">Taxable</th><th class="r">PAYE</th><th class="r">UIF</th><th class="r">Net pay</th></tr></thead>
                <tr><td class="muted">{{ $run->tax_year }}</td><td class="r">{{ $m($ytd['gross'] ?? 0) }}</td><td class="r">{{ $m($ytd['taxable'] ?? 0) }}</td><td class="r">{{ $m($ytd['paye'] ?? 0) }}</td><td class="r">{{ $m($ytd['uif'] ?? 0) }}</td><td class="r">{{ $m($ytd['net'] ?? 0) }}</td></tr>
            </table>
        @endif
        @php
            $fd = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
            $leaveLine = collect($w['leave_taken'] ?? [])->map(fn ($v, $k) => $k.' taken '.$fd($v))
                ->concat(collect($w['leave_balances'] ?? [])->map(fn ($v, $k) => $k.' balance '.$fd($v).' days'))->implode(' · ');
        @endphp
        @if ($leaveLine)
            <div class="muted" style="margin-top:8px;font-size:12px"><b>Leave:</b> {{ $leaveLine }}</div>
        @endif
        <div class="foot">PAYE: {{ $w['periods_per_year'] ?? 12 }} pay periods a year · annual taxable income {{ $m($w['annual_taxable_income'] ?? 0) }}@if (($w['retirement_deduction_annual'] ?? 0) > 0) after retirement fund deductions of {{ $m($w['retirement_deduction_annual']) }}@endif · rebates {{ $m($w['rebates'] ?? 0) }}@if (($w['medical_credits_period'] ?? 0) > 0) · medical tax credits {{ $m($w['medical_credits_period']) }} this period @endif @if (($w['paye_irregular'] ?? 0) > 0) · tax on irregular payments {{ $m($w['paye_irregular']) }}@endif.</div>
    </div>
@endforeach
@endsection
