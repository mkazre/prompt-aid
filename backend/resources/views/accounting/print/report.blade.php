@extends('accounting.print.layout')
@section('title', $title)
@section('body')
<div class="sheet" style="max-width:1180px">
    <div class="head">
        <div>
            <div class="brand">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
            <div class="muted">{{ $title }}</div>
        </div>
        <div style="text-align:right">
            <h1>{{ $title }}</h1>
            <div class="muted">{{ $range }}</div>
            <div class="muted" style="font-size:11px">Printed {{ now()->format('j M Y H:i') }}</div>
        </div>
    </div>
    @include('accounting.reports.body', ['report' => $report, 'data' => $data, 'ledgerUrl' => null])
</div>
@endsection
