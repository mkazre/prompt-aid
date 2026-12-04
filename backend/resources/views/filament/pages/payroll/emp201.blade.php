<x-filament-panels::page>
@php extract(\App\Filament\Pages\Payroll\PayrollPage::styles()); @endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="{{ $bar }}">
        <label style="{{ $flab }}">Month
            <select wire:model.live="month" style="{{ $input }}">@foreach ($months as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        </label>
        <div style="margin-left:auto;font-size:13px;color:#6b7280">Due <b>{{ \Carbon\Carbon::parse($e['due_date'])->format('j M Y') }}</b>
            @if ($e['paid_entry']) · <span style="color:#1F7A4C;font-weight:700">Paid {{ \Carbon\Carbon::parse($e['paid_on'])->format('j M') }} ({{ $e['paid_entry'] }})</span>@endif</div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px">
        <div style="{{ $card }}"><div style="{{ $lab }}">PAYE</div><div style="{{ $val }}">{{ $m($e['paye']) }}</div></div>
        <div style="{{ $card }}"><div style="{{ $lab }}">ETI used</div><div style="{{ $val }};color:#1F7A4C">{{ $m($e['eti_utilised']) }}</div>
            <div style="font-size:12px;color:#6b7280">carried forward {{ $m($e['eti_carried_forward']) }}</div></div>
        <div style="{{ $card }}"><div style="{{ $lab }}">SDL</div><div style="{{ $val }}">{{ $m($e['sdl']) }}</div></div>
        <div style="{{ $card }}"><div style="{{ $lab }}">UIF</div><div style="{{ $val }}">{{ $m($e['uif']) }}</div></div>
        <div style="{{ $card }}"><div style="{{ $lab }}">Pay to SARS</div><div style="{{ $val }};color:#D0211C">{{ $m($e['total']) }}</div>
            <div style="font-size:12px;color:#6b7280">{{ $e['employees'] }} employees</div></div>
    </div>
    <div style="{{ $panel }}">
        <div style="font-weight:800;margin-bottom:10px">Last 12 months</div>
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Month</th><th style="{{ $thr }}">PAYE</th><th style="{{ $thr }}">ETI used</th><th style="{{ $thr }}">SDL</th><th style="{{ $thr }}">UIF</th><th style="{{ $thr }}">Payable</th><th style="{{ $th }}">Due</th><th style="{{ $th }}">Status</th></tr></thead>
            <tbody>
            @foreach ($history as $h)
                <tr wire:click="$set('month', '{{ $h['period'] }}')" style="cursor:pointer">
                    <td style="{{ $td }};font-weight:700">{{ $h['label'] }}</td>
                    <td style="{{ $tr }}">{{ $m($h['paye']) }}</td><td style="{{ $tr }}">{{ $m($h['eti_utilised']) }}</td><td style="{{ $tr }}">{{ $m($h['sdl']) }}</td>
                    <td style="{{ $tr }}">{{ $m($h['uif']) }}</td><td style="{{ $tr }};font-weight:700">{{ $m($h['total']) }}</td>
                    <td style="{{ $td }}">{{ \Carbon\Carbon::parse($h['due_date'])->format('j M Y') }}</td>
                    <td style="{{ $td }}">
                        @if ($h['paid_entry'])<span style="color:#1F7A4C;font-weight:700">Paid</span>
                        @elseif ($h['total'] <= 0)<span style="color:#6b7280">Nothing due</span>
                        @elseif (\Carbon\Carbon::parse($h['due_date'])->isPast())<span style="color:#C8102E;font-weight:700">Overdue</span>
                        @else<span style="color:#B7791F;font-weight:700">Due</span>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div style="font-size:12px;color:#6b7280;margin-top:10px">Submit the EMP201 on SARS eFiling by the 7th (the last business day before it when the 7th is a weekend) and pay with the PRN it gives you; then record the payment here.</div>
    </div>
</div>
</x-filament-panels::page>
