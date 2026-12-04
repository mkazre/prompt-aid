@extends('accounting.print.layout')
@php
    $v = $a->vacancy; $co = $company['company_name'] ?: 'Prompt Aid';
    $m = fn ($x) => 'R '.number_format((float) $x, 2, '.', ' ');
    $type = \App\Models\Accounting\Employee::EMPLOYMENT_TYPES[$v->employment_type] ?? 'Permanent';
@endphp
@section('title', 'Offer of employment — '.$a->name)
@section('body')
<div class="sheet" style="line-height:1.6;font-size:14px">
    @include('hr.print._head', ['heading' => 'Offer of employment', 'sub' => $v->reference, 'date' => ($a->offer_sent_at ?? now())->format('j F Y')])
    <p><b>{{ $a->name }}</b>@if ($a->location)<br>{{ $a->location }}@endif<br>{{ $a->email }}</p>
    <p>Dear {{ $a->first_name }},</p>
    <p>Following your application and interview, we are pleased to offer you the position of <b>{{ $v->title }}</b>@if ($v->department) in the {{ $v->department->name }} department @endif at {{ $co }}, on the terms below.</p>
    <table style="margin:14px 0">
        <tr><td class="muted" style="width:38%">Position</td><td><b>{{ $v->title }}</b></td></tr>
        <tr><td class="muted">Type of employment</td><td>{{ $type }}</td></tr>
        <tr><td class="muted">Start date</td><td><b>{{ $a->offer_start_date?->format('l, j F Y') }}</b></td></tr>
        @if ($v->location)<tr><td class="muted">Place of work</td><td>{{ $v->location }}</td></tr>@endif
        @if ($v->hiringManager)<tr><td class="muted">Reporting to</td><td>{{ $v->hiringManager->name }}@if ($v->hiringManager->job_title), {{ $v->hiringManager->job_title }}@endif</td></tr>@endif
        <tr><td class="muted">Remuneration</td><td><b>{{ $m($a->offer_salary) }}</b> gross per month, paid monthly by EFT, less statutory deductions (PAYE and UIF)</td></tr>
        <tr><td class="muted">Probation</td><td>3 months, to assess your suitability for the role</td></tr>
        <tr><td class="muted">Leave</td><td>As in the Basic Conditions of Employment Act: 15 working days' annual leave a year, sick leave and family responsibility leave</td></tr>
    </table>
    <p>This offer depends on satisfactory reference checks and on the documents we need to employ you: a certified copy of your ID, proof of qualifications and professional registration (where applicable), your income tax number and a bank confirmation letter. A written contract of employment with your full conditions of employment will be given to you before you start.</p>
    <p>Please confirm your acceptance by signing below and returning a copy to us @if ($v->closing_date) by {{ now()->addDays(5)->format('j F Y') }}@endif. We look forward to welcoming you to the team.</p>
    <p style="margin-top:28px">Yours sincerely,</p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:40px">
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">For {{ $co }} · name and signature</div>
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">Date</div>
    </div>
    <h3 style="margin:36px 0 6px">Acceptance</h3>
    <p>I, <b>{{ $a->name }}</b>, accept this offer of employment on the terms above.</p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:40px">
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">Signature</div>
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">Date</div>
    </div>
</div>
@endsection
