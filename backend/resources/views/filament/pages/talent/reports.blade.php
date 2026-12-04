<x-filament-panels::page>
@php extract(\App\Filament\Pages\Payroll\PayrollPage::styles()); $right = $r['right'] ?? []; @endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="{{ $bar }}">
        <label style="{{ $flab }}">Report
            <select wire:model.live="report" style="{{ $input }};min-width:220px">
                @foreach ($this->reports() as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
        </label>
        @if ($report === 'performance')
            <label style="{{ $flab }}">Review cycle
                <select wire:model.live="cycle" style="{{ $input }};min-width:220px">
                    @foreach ($cycles as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </label>
        @else
            @if ($report !== 'headcount')
                <label style="{{ $flab }}">From <input type="date" wire:model.live="from" style="{{ $input }}"></label>
            @endif
            <label style="{{ $flab }}">{{ $report === 'headcount' ? 'As at' : 'To' }} <input type="date" wire:model.live="to" style="{{ $input }}"></label>
        @endif
    </div>

    @if (! empty($r['cards']))
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px">
            @foreach ($r['cards'] as $label => $value)
                <div style="{{ $card }}"><div style="{{ $lab }}">{{ $label }}</div><div style="{{ $val }}">{{ $value }}</div></div>
            @endforeach
        </div>
    @endif

    <div style="{{ $panel }}">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr>@foreach ($r['head'] as $i => $h)<th style="{{ in_array($i, $right, true) ? $thr : $th }}">{{ $h }}</th>@endforeach</tr></thead>
            <tbody>
            @forelse ($r['rows'] as $row)
                <tr>@foreach (array_values($row) as $i => $c)<td style="{{ in_array($i, $right, true) ? $tr : $td }}">{{ $c === null || $c === '' ? '—' : $c }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($r['head']) }}" style="{{ $td }};color:#6b7280">Nothing for this period.</td></tr>
            @endforelse
            </tbody>
        </table>
        @if (! empty($r['note']))<div style="font-size:12px;color:#6b7280;margin-top:10px">{{ $r['note'] }}</div>@endif
    </div>
</div>
</x-filament-panels::page>
