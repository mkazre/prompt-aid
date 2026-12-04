<x-filament-panels::page>
@php $m = fn ($v) => \App\Filament\Resources\Accounting\Support\Acc::money($v); @endphp
<div style="display:grid;gap:16px">
    <div style="border:1px solid rgba(127,127,127,.18);border-radius:14px;padding:14px 16px;font-size:13px;line-height:1.6">
        Closing a year posts one journal on the last day of the year that moves the year's profit (or loss) from the income and expense accounts into
        <i>Retained Earnings</i>, and locks every date up to the year end so nothing can be changed. Reports still show the closed year's income and expenses.
        Reopen a year (latest first) if an adjustment is needed. <b>Books locked up to:</b> {{ $lock ? $lock->format('j M Y') : 'not locked' }}.
    </div>
    <div style="border:1px solid rgba(127,127,127,.18);border-radius:14px;overflow:auto">
        <table style="width:100%;border-collapse:collapse;font-size:13px">
            <thead><tr style="font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#6b7280">
                <th style="text-align:left;padding:10px">Financial year</th><th style="text-align:right;padding:10px">Net profit / (loss)</th><th style="text-align:left;padding:10px">Status</th><th style="padding:10px"></th></tr></thead>
            @foreach ($years as $y)
                <tr style="border-top:1px solid rgba(127,127,127,.12)">
                    <td style="padding:10px;font-weight:700">{{ $y['label'] }}</td>
                    <td style="padding:10px;text-align:right;font-variant-numeric:tabular-nums;color:{{ $y['net_profit'] < 0 ? '#C8102E' : 'inherit' }}">{{ $m($y['net_profit']) }}</td>
                    <td style="padding:10px">
                        @if ($y['status'] === 'closed')
                            <span style="padding:2px 10px;border-radius:999px;background:#1F7A4C1a;color:#1F7A4C;font-weight:700;font-size:12px">Closed</span>
                            <span style="color:#6b7280;font-size:12px">{{ $y['closed_at']?->format('j M Y') }} @if ($y['closed_by']) by {{ $y['closed_by'] }}@endif</span>
                        @elseif ($y['status'] === 'open_past')
                            <span style="padding:2px 10px;border-radius:999px;background:#B7791F1a;color:#B7791F;font-weight:700;font-size:12px">Ended, not closed</span>
                        @else
                            <span style="padding:2px 10px;border-radius:999px;background:#1F4E7A1a;color:#1F4E7A;font-weight:700;font-size:12px">Current year</span>
                        @endif
                    </td>
                    <td style="padding:10px;text-align:right">
                        @if ($y['status'] === 'open_past')
                            <x-filament::button size="sm" color="success" icon="heroicon-o-lock-closed" wire:click="close({{ $y['year'] }})"
                                wire:confirm="Close {{ $y['label'] }}? Profit moves to retained earnings and the year is locked.">Close year</x-filament::button>
                        @elseif ($y['status'] === 'closed')
                            <x-filament::button size="sm" color="gray" icon="heroicon-o-lock-open" wire:click="reopen({{ $y['year'] }})"
                                wire:confirm="Reopen {{ $y['label'] }}? The closing journal is voided and the lock date moves back.">Reopen</x-filament::button>
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
    </div>
</div>
</x-filament-panels::page>
