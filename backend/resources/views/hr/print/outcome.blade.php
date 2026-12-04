@extends('accounting.print.layout')
@php
    $e = $c->employee; $co = $company['company_name'] ?: 'Prompt Aid';
    $O = \App\Models\Hr\DisciplinaryCase::OUTCOMES;
    $isWarning = in_array($c->outcome, \App\Models\Hr\DisciplinaryCase::WARNINGS, true);
@endphp
@section('title', ($O[$c->outcome] ?? 'Outcome').' — '.$e->name)
@section('body')
<div class="sheet" style="line-height:1.6;font-size:14px">
    @include('hr.print._head', ['heading' => $isWarning ? $O[$c->outcome] : 'Outcome of disciplinary matter', 'sub' => $c->reference.' · Confidential', 'date' => $c->outcome_date?->format('j F Y')])
    <p><b>To:</b> {{ $e->name }}@if ($e->employee_number) ({{ $e->employee_number }})@endif @if ($e->job_title)· {{ $e->job_title }}@endif</p>
    <table style="margin:10px 0 16px">
        <tr><td class="muted" style="width:30%">Matter</td><td><b>{{ $c->offence }}</b></td></tr>
        @if ($c->incident_date)<tr><td class="muted">Date of incident</td><td>{{ $c->incident_date->format('j F Y') }}</td></tr>@endif
        @if ($c->hearing_at)<tr><td class="muted">Hearing held</td><td>{{ $c->hearing_at->format('j F Y') }}@if ($c->chairperson) · chaired by {{ $c->chairperson }}@endif</td></tr>@endif
        <tr><td class="muted">Outcome</td><td><b>{{ $O[$c->outcome] ?? $c->outcome }}</b></td></tr>
        @if ($c->warning_expires_on)<tr><td class="muted">Valid until</td><td><b>{{ $c->warning_expires_on->format('j F Y') }}</b></td></tr>@endif
        @if ($c->appeal_outcome)<tr><td class="muted">Appeal</td><td>{{ \App\Models\Hr\DisciplinaryCase::APPEAL_OUTCOMES[$c->appeal_outcome] }}</td></tr>@endif
    </table>
    @if ($c->outcome_notes)
        <h3 style="margin:0 0 6px">Findings and reasons</h3>
        <div style="white-space:pre-line">{{ $c->outcome_notes }}</div>
    @endif
    @if ($isWarning)
        <p>This warning stays on your record until the date above and may be taken into account if there is further misconduct of a similar nature in that time. We expect the conduct described above not to happen again; please speak to your manager or HR if you need support.</p>
        @if ($warnings->isNotEmpty())
            <p><b>Other warnings currently on record:</b> {{ $warnings->map(fn ($w) => $O[$w->outcome].' ('.$w->offence.', until '.$w->warning_expires_on->format('j M Y').')')->implode('; ') }}.</p>
        @endif
    @elseif ($c->outcome === 'dismissal')
        <p>Your employment ends on the date of this letter. Your final pay, any leave pay owed, your certificate of service and the UI-19 for your UIF claim will follow. If you dispute the fairness of the dismissal you may refer it to the CCMA (or the relevant bargaining council) within 30 days.</p>
    @endif
    <p>You may appeal against this outcome by giving HR your written grounds within <b>5 working days</b>.</p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:36px">
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">For {{ $co }} · name and signature</div>
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">Employee · signature and date</div>
    </div>
    @if ($c->acknowledged_at)
        <div class="foot">Acknowledged by the employee in self-service on {{ $c->acknowledged_at->format('j F Y H:i') }}.@if ($c->employee_comment) Employee comment: “{{ $c->employee_comment }}”@endif</div>
    @else
        <div class="foot">Signing confirms receipt only, not agreement.</div>
    @endif
</div>
@endsection
