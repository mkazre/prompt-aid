<x-filament-panels::page>
@php extract(\App\Filament\Pages\Payroll\PayrollPage::styles()); @endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="{{ $bar }}">
        <label style="{{ $flab }}">Assessment year
            <select wire:model.live="year" style="{{ $input }}">@foreach ($years as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        </label>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
        <div style="{{ $card }}"><div style="{{ $lab }}">Employees</div><div style="{{ $val }}">{{ $d['employees'] ?? count($d['rows']) }}</div></div>
        <div style="{{ $card }}"><div style="{{ $lab }}">Total earnings</div><div style="{{ $val }}">{{ $m($d['total']) }}</div></div>
        <div style="{{ $card }}"><div style="{{ $lab }}">Assessable earnings</div><div style="{{ $val }};color:#D0211C">{{ $m($d['capped_total']) }}</div>
            <div style="font-size:12px;color:#6b7280">{{ $d['ceiling'] ? 'Capped at '.$m($d['ceiling']).' per employee' : 'No ceiling set (Payroll setup → SARS tax tables)' }}</div></div>
    </div>
    <div style="{{ $panel }}">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Employee</th><th style="{{ $thr }}">Pay periods</th><th style="{{ $thr }}">Earnings</th><th style="{{ $thr }}">Assessable</th></tr></thead>
            <tbody>
            @forelse ($d['rows'] as $r)
                <tr><td style="{{ $td }};font-weight:700">{{ $r['employee']->name }}</td><td style="{{ $tr }}">{{ $r['months'] }}</td><td style="{{ $tr }}">{{ $m($r['earnings']) }}</td><td style="{{ $tr }};font-weight:700">{{ $m($r['capped']) }}</td></tr>
            @empty
                <tr><td colspan="4" style="{{ $td }};color:#6b7280">No finalised payroll in this year.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="font-size:12px;color:#6b7280;margin-top:10px">Submit the Return of Earnings on CompEasy (Compensation Fund) — usually 1 April to 31 May — for the March–February assessment year.</div>
    </div>
</div>
</x-filament-panels::page>
