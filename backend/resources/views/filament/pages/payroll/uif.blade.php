<x-filament-panels::page>
@php extract(\App\Filament\Pages\Payroll\PayrollPage::styles()); @endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="{{ $bar }}">
        <label style="{{ $flab }}">Month
            <select wire:model.live="month" style="{{ $input }}">@foreach ($months as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        </label>
        <div style="margin-left:auto;font-size:13px;color:#6b7280">{{ count($rows) }} employees · contributions {{ $m(collect($rows)->sum('contribution')) }}</div>
    </div>
    <div style="{{ $panel }}">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Employee</th><th style="{{ $th }}">ID / passport</th><th style="{{ $th }}">Employed</th><th style="{{ $th }}">Status</th><th style="{{ $thr }}">Gross</th><th style="{{ $thr }}">UIF remuneration</th><th style="{{ $thr }}">Contribution</th><th style="{{ $thr }}">Hours</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td style="{{ $td }};font-weight:700">{{ $r['surname'] }}, {{ $r['first_names'] }}</td>
                    <td style="{{ $td }}">{{ $r['id_number'] ?: $r['other_number'] ?: '—' }}</td>
                    <td style="{{ $td }};font-size:12px">{{ $r['start_date'] }}@if ($r['end_date']) → {{ $r['end_date'] }}@endif</td>
                    <td style="{{ $td }}">{{ $r['status'] === '01' ? 'Active' : 'Terminated ('.$r['status'].')' }}@if ($r['non_contributor_reason'])<div style="font-size:12px;color:#6b7280">Non-contributor: {{ $r['non_contributor_reason'] }}</div>@endif</td>
                    <td style="{{ $tr }}">{{ $m($r['gross']) }}</td><td style="{{ $tr }}">{{ $m($r['uif_remuneration']) }}</td>
                    <td style="{{ $tr }};font-weight:700">{{ $m($r['contribution']) }}</td><td style="{{ $tr }}">{{ $r['hours'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="{{ $td }};color:#6b7280">No finalised payroll in this month.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="font-size:12px;color:#6b7280;margin-top:10px">Declare monthly on uFiling (ufiling.labour.gov.za). Leavers need a UI-19 — print it from the employee's record.</div>
    </div>
</div>
</x-filament-panels::page>
