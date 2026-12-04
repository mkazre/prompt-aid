@extends('accounting.print.layout')
@php $m = fn ($v) => ((float) $v < 0 ? '-R ' : 'R ').number_format(abs((float) $v), 2, '.', ' '); @endphp
@section('title', 'Statement — '.$contact->name)
@section('body')
<div class="sheet">
    <div class="head">
        <div>
            <div class="brand">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
            <div class="muted" style="white-space:pre-line">{{ $company['company_address'] }}</div>
        </div>
        <div style="text-align:right">
            <h1>Statement</h1>
            <div class="muted">{{ \Carbon\Carbon::parse($from)->format('j M Y') }} – {{ \Carbon\Carbon::parse($to)->format('j M Y') }}</div>
        </div>
    </div>
    <div class="box" style="margin-bottom:18px">
        <div style="font-weight:700;font-size:15px">{{ $contact->name }}</div>
        @if ($contact->address)<div style="white-space:pre-line">{{ $contact->address }}</div>@endif
        @if ($contact->email)<div class="muted">{{ $contact->email }}</div>@endif
    </div>

    @forelse ($sections as $s)
        <h3 style="margin:18px 0 6px">{{ $s['title'] }}</h3>
        <table>
            <thead><tr><th>Date</th><th>Reference</th><th>Description</th><th class="r">{{ $s['sign'] > 0 ? 'Charged' : 'Paid out' }}</th><th class="r">{{ $s['sign'] > 0 ? 'Received' : 'Earned' }}</th><th class="r">Balance</th></tr></thead>
            <tbody>
            <tr><td colspan="5"><i>Opening balance</i></td><td class="r">{{ $m($s['opening']) }}</td></tr>
            @foreach ($s['lines'] as $l)
                <tr>
                    <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($l['date'])->format('d M Y') }}</td>
                    <td>{{ $l['ref'] }}</td>
                    <td>{{ $l['description'] }}</td>
                    <td class="r">{{ $l['debit'] ? $m($l['debit']) : '' }}</td>
                    <td class="r">{{ $l['credit'] ? $m($l['credit']) : '' }}</td>
                    <td class="r">{{ $m($l['balance']) }}</td>
                </tr>
            @endforeach
            <tr class="tot"><td colspan="5">Closing balance</td><td class="r">{{ $m($s['closing']) }}</td></tr>
            </tbody>
        </table>
    @empty
        <p class="muted">No transactions with this contact in the period.</p>
    @endforelse
</div>
@endsection
