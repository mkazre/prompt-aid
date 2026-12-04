<x-filament-panels::page>
@php extract(\App\Filament\Pages\Payroll\PayrollPage::styles()); @endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="{{ $bar }}">
        <label style="{{ $flab }}">Tax year
            <select wire:model.live="year" style="{{ $input }}">@foreach ($years as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        </label>
        <label style="{{ $flab }}">Reconciliation
            <select wire:model.live="interim" style="{{ $input }}"><option value="0">Annual (March – February)</option><option value="1">Interim (March – August)</option></select>
        </label>
        @if (! $settings->paye_reference)<div style="color:#C8102E;font-size:13px;font-weight:700">Add the PAYE reference under Payroll setup → Settings</div>@endif
    </div>
    @if ($recon)
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
            <div style="{{ $card }}"><div style="{{ $lab }}">PAYE declared (EMP201s)</div><div style="{{ $val }}">{{ $m($recon['declared']['paye']) }}</div></div>
            <div style="{{ $card }}"><div style="{{ $lab }}">PAYE on certificates</div><div style="{{ $val }}">{{ $m($recon['certificates']['paye']) }}</div>
                @php $diff = round($recon['declared']['paye'] - $recon['certificates']['paye'], 2); @endphp
                <div style="font-size:12px;font-weight:700;color:{{ abs($diff) < 0.01 ? '#1F7A4C' : '#C8102E' }}">{{ abs($diff) < 0.01 ? 'Reconciles' : 'Difference '.$m($diff) }}</div></div>
            <div style="{{ $card }}"><div style="{{ $lab }}">UIF · SDL</div><div style="{{ $val }}">{{ $m($recon['declared']['uif'] + $recon['declared']['sdl']) }}</div></div>
            <div style="{{ $card }}"><div style="{{ $lab }}">ETI claimed</div><div style="{{ $val }}">{{ $m($recon['declared']['eti']) }}</div></div>
            <div style="{{ $card }}"><div style="{{ $lab }}">Certificates</div><div style="{{ $val }}">{{ $recon['certificates']['count'] }}</div>
                <div style="font-size:12px;color:#6b7280">{{ $recon['certificates']['irp5'] }} IRP5 · {{ $recon['certificates']['count'] - $recon['certificates']['irp5'] }} IT3(a)</div></div>
        </div>
    @endif
    <div style="{{ $panel }}">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Employee</th><th style="{{ $th }}">Type</th><th style="{{ $th }}">Certificate no.</th><th style="{{ $th }}">Period</th><th style="{{ $thr }}">Gross</th><th style="{{ $thr }}">PAYE</th><th style="{{ $th }}">Check</th><th style="{{ $th }}"></th></tr></thead>
            <tbody>
            @forelse ($certs as $c)
                @php $e = $c['employee']; $issues = array_filter([! $e->tax_number ? 'no tax number' : null, ! $e->id_number && ! $e->passport_number ? 'no ID / passport' : null, ! $e->date_of_birth ? 'no date of birth' : null]); @endphp
                <tr>
                    <td style="{{ $td }};font-weight:700">{{ $e->name }}<div style="font-weight:400;font-size:12px;color:#6b7280">{{ $e->employee_number }}</div></td>
                    <td style="{{ $td }}">{{ $c['type'] }}</td>
                    <td style="{{ $td }};font-size:12px">{{ $c['number'] }}</td>
                    <td style="{{ $td }};font-size:12px">{{ \Carbon\Carbon::parse($c['period_from'])->format('j M Y') }} – {{ \Carbon\Carbon::parse($c['period_to'])->format('j M Y') }}</td>
                    <td style="{{ $tr }}">{{ $m($c['gross']) }}</td>
                    <td style="{{ $tr }};font-weight:700">{{ $m($c['paye']) }}</td>
                    <td style="{{ $td }};font-size:12px;color:{{ $issues ? '#C8102E' : '#1F7A4C' }}">{{ $issues ? 'Fix: '.implode(', ', $issues) : 'OK' }}</td>
                    <td style="{{ $td }}"><a href="{{ route('payroll.print.certificates', ['year' => $year, 'interim' => $interim ? 1 : 0, 'employee' => $e->id]) }}" target="_blank" style="color:#D0211C;font-weight:700">View</a></td>
                </tr>
            @empty
                <tr><td colspan="8" style="{{ $td }};color:#6b7280">No finalised payroll in this tax year yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="font-size:12px;color:#6b7280;margin-top:10px">Interim reconciliation: by 31 October. Annual: 1 April – 31 May. Export the e@syFile file, import it into e@syFile Employer, fix anything it flags, then submit and issue the certificates.</div>
    </div>
</div>
</x-filament-panels::page>
