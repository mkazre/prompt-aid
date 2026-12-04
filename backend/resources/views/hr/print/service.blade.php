@extends('accounting.print.layout')
@php
    $co = $company['company_name'] ?: 'Prompt Aid';
    $per = ['salary' => ' per '.(['weekly' => 'week', 'fortnightly' => 'fortnight'][$e->pay_frequency] ?? 'month'), 'hourly' => ' per hour', 'daily' => ' per day'][$pay['basis'] ?? 'salary'] ?? '';
@endphp
@section('title', 'Certificate of service — '.$e->name)
@section('body')
<div class="sheet" style="line-height:1.7;font-size:14px">
    @include('hr.print._head', ['heading' => 'Certificate of service', 'sub' => 'Basic Conditions of Employment Act, section 42'])
    <p>This is to certify that</p>
    <table style="margin:10px 0 18px">
        <tr><td class="muted" style="width:38%">Employee</td><td><b>{{ $e->title ? $e->title.' ' : '' }}{{ trim(($e->first_name ?: '').' '.($e->last_name ?: '')) ?: $e->name }}</b></td></tr>
        @if ($e->id_number)<tr><td class="muted">Identity number</td><td>{{ $e->id_number }}</td></tr>@endif
        <tr><td class="muted">was employed by</td><td><b>{{ $co }}</b>@if (! empty($company['company_address']))<br><span class="muted" style="white-space:pre-line">{{ $company['company_address'] }}</span>@endif</td></tr>
        <tr><td class="muted">from</td><td><b>{{ ($e->group_join_date ?? $e->start_date)?->format('j F Y') ?? '—' }}</b></td></tr>
        <tr><td class="muted">to</td><td><b>{{ $e->end_date->format('j F Y') }}</b></td></tr>
        <tr><td class="muted">as</td><td><b>{{ $e->job_title ?: $e->position?->title ?: '—' }}</b>@if ($e->department) ({{ $e->department->name }})@endif</td></tr>
        <tr><td class="muted">Remuneration at the date of leaving</td><td><b>R {{ number_format((float) $pay['amount'], 2, '.', ' ') }}</b>{{ $per }}</td></tr>
        @if ($withReason && $e->termination_reason)
            <tr><td class="muted">Reason for leaving</td><td>{{ \App\Models\Accounting\Employee::TERMINATION_REASONS[$e->termination_reason] ?? '' }}</td></tr>
        @endif
    </table>
    <p>We thank {{ $e->first_name ?: $e->name }} for their service.</p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:48px">
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">For {{ $co }} · name, signature and capacity</div>
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">Date and company stamp</div>
    </div>
    <div class="foot">The reason for termination is shown only at the employee's request (BCEA s42(1)(e)).</div>
</div>
@endsection
