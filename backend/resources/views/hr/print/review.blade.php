@extends('accounting.print.layout')
@php $e = $r->employee; @endphp
@section('title', $r->cycle->name.' — '.$e->name)
@section('body')
<div class="sheet" style="line-height:1.5">
    @include('hr.print._head', ['heading' => 'Performance review', 'sub' => $r->cycle->name.' · '.$r->cycle->period_start->format('j M Y').' – '.$r->cycle->period_end->format('j M Y')])
    <div class="grid2">
        <div class="box"><div class="muted" style="font-size:11px;text-transform:uppercase">Employee</div><b>{{ $e->name }}</b>
            <div>{{ collect([$e->job_title, $e->department?->name])->filter()->implode(' · ') }}</div></div>
        <div class="box"><div class="muted" style="font-size:11px;text-transform:uppercase">Manager</div><b>{{ $r->reviewer?->name ?? 'HR' }}</b>
            <div>{{ \App\Models\Hr\Review::STATUSES[$r->status] ?? $r->status }}</div></div>
    </div>
    {!! $detail !!}
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:44px">
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">Employee · signature and date</div>
        <div style="border-top:1px solid #101012;padding-top:6px" class="muted">Manager · signature and date</div>
    </div>
    <div class="foot">Rating scale: 1 Unacceptable · 2 Needs improvement · 3 Meets expectations · 4 Exceeds expectations · 5 Outstanding.</div>
</div>
@endsection
