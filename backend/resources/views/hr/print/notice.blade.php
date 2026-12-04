@extends('accounting.print.layout')
@php $e = $c->employee; $co = $company['company_name'] ?: 'Prompt Aid'; @endphp
@section('title', 'Notice of disciplinary hearing — '.$e->name)
@section('body')
<div class="sheet" style="line-height:1.6;font-size:14px">
    @include('hr.print._head', ['heading' => 'Notice to attend a disciplinary hearing', 'sub' => $c->reference.' · Confidential', 'date' => $c->notice_issued_at?->format('j F Y')])
    <p><b>To:</b> {{ $e->name }}@if ($e->employee_number) ({{ $e->employee_number }})@endif @if ($e->job_title)· {{ $e->job_title }}@endif @if ($e->department)· {{ $e->department->name }}@endif</p>
    <p>You are required to attend a disciplinary hearing:</p>
    <table style="margin:10px 0 16px">
        <tr><td class="muted" style="width:30%">Date and time</td><td><b>{{ $c->hearing_at?->format('l, j F Y \a\t H:i') }}</b></td></tr>
        <tr><td class="muted">Venue</td><td>{{ $c->hearing_location ?: 'To be confirmed' }}</td></tr>
        @if ($c->chairperson)<tr><td class="muted">Chairperson</td><td>{{ $c->chairperson }}</td></tr>@endif
    </table>
    <h3 style="margin:0 0 6px">Charges</h3>
    <div style="white-space:pre-line;border:1px solid #e5e2dc;border-radius:8px;padding:10px 14px">{{ $c->charges }}</div>
    @if ($c->suspended)
        <p>You remain on precautionary suspension on full pay until the hearing. Please do not come to work or contact witnesses about the matter unless arranged with HR.</p>
    @endif
    <h3 style="margin:18px 0 6px">Your rights</h3>
    <ul style="margin:0;padding-left:20px">
        <li>You may be represented by a fellow employee or a shop steward of a recognised trade union.</li>
        <li>You may bring and call witnesses, and question the employer's witnesses.</li>
        <li>You may use an interpreter if you need one (tell HR beforehand).</li>
        <li>You may present evidence and say anything in mitigation before a sanction is decided.</li>
        <li>You may ask for a short postponement if you need more time to prepare.</li>
        <li>If you do not attend without a valid reason, the hearing may go ahead without you.</li>
    </ul>
    <p style="margin-top:18px">Issued on behalf of {{ $co }}.</p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:36px">
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">Issued by · name and signature</div>
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">Received by the employee · signature and date</div>
    </div>
    <div class="foot">Receipt of this notice does not mean the employee agrees with the charges.</div>
</div>
@endsection
