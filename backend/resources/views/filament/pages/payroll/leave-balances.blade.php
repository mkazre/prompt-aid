<x-filament-panels::page>
@php extract(\App\Filament\Pages\Payroll\PayrollPage::styles()); $fd = fn ($v) => \App\Services\Hr\LeaveService::fmt((float) $v); @endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="{{ $bar }}">
        <label style="{{ $flab }}">As at
            <input type="date" wire:model.live="asAt" style="{{ $input }}">
        </label>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
        <div style="{{ $card }}"><div style="{{ $lab }}">Employees</div><div style="{{ $val }}">{{ count($d['rows']) }}</div></div>
        <div style="{{ $card }}"><div style="{{ $lab }}">Leave pay liability</div><div style="{{ $val }};color:#D0211C">{{ $m($d['total']) }}</div>
            <div style="font-size:12px;color:#6b7280">Annual leave owed × daily rate (provision for leave pay)</div></div>
    </div>
    <div style="{{ $panel }}">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Employee</th>
                @foreach ($d['types'] as $t)<th style="{{ $thr }}">{{ $t->name }}</th>@endforeach
                <th style="{{ $thr }}">Daily rate</th><th style="{{ $thr }}">Liability</th></tr></thead>
            <tbody>
            @forelse ($d['rows'] as $r)
                <tr><td style="{{ $td }};font-weight:700">{{ $r['employee']->name }} <span style="color:#6b7280;font-weight:400">{{ $r['employee']->employee_number }}</span></td>
                    @foreach ($r['balances'] as $v)<td style="{{ $tr }};{{ $v < 0 ? 'color:#C8102E' : '' }}">{{ $fd($v) }}</td>@endforeach
                    <td style="{{ $tr }}">{{ $m($r['daily_rate']) }}</td><td style="{{ $tr }};font-weight:700">{{ $m($r['value']) }}</td></tr>
            @empty
                <tr><td colspan="{{ count($d['types']) + 3 }}" style="{{ $td }};color:#6b7280">No active employees.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="font-size:12px;color:#6b7280;margin-top:10px">Balances include leave booked for later dates. Correct opening balances on each employee's Leave tab (Adjust balance).</div>
    </div>
</div>
</x-filament-panels::page>
