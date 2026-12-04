<x-filament-panels::page>
@php
    $m = fn ($v) => \App\Filament\Resources\Accounting\Support\Acc::money($v);
    $in = 'width:130px;height:34px;padding:0 8px;border-radius:8px;border:1px solid rgba(127,127,127,.35);background:transparent;text-align:right;font-variant-numeric:tabular-nums';
    $td = 'padding:6px 10px;border-bottom:1px solid rgba(127,127,127,.12);font-size:13px';
@endphp
<div style="display:grid;gap:16px">
    <div style="border:1px solid rgba(127,127,127,.18);border-radius:14px;padding:14px 16px;font-size:13px;line-height:1.6">
        <b>Moving from another system?</b> Enter the trial balance as at the day <i>before</i> you start using Prompt Aid's books.
        Leave out debtors and creditors: capture each unpaid customer invoice and supplier bill under Invoices / Bills instead (dated as originally issued),
        so each one can be paid off. Any difference goes to <i>Opening Balance Equity</i>. Saving again replaces the previous opening balances.
        @if ($entry)<div style="margin-top:6px;color:#1F7A4C">Currently posted: {{ $entry->number }} as at {{ $entry->date->format('j M Y') }}.</div>@endif
    </div>
    <div style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
        <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:600">Balances as at
            <input type="date" wire:model="date" style="height:38px;padding:0 10px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent">
        </label>
        <div style="margin-left:auto;font-size:13px">Debits <b>{{ $m($totalDebit) }}</b> · Credits <b>{{ $m($totalCredit) }}</b>
            · Difference to equity <b style="color:{{ abs($difference) < 0.01 ? '#1F7A4C' : '#B7791F' }}">{{ $m($difference) }}</b></div>
        <x-filament::button wire:click="save" icon="heroicon-o-check">Save opening balances</x-filament::button>
    </div>
    <div style="border:1px solid rgba(127,127,127,.18);border-radius:14px;overflow:auto">
        <table style="width:100%;border-collapse:collapse">
            @foreach (['asset' => 'Assets', 'liability' => 'Liabilities', 'equity' => 'Equity'] as $type => $label)
                <tr><td colspan="4" style="padding:12px 10px 6px;font-weight:800;font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:#D0211C">{{ $label }}</td></tr>
                @foreach ($accounts[$type] ?? [] as $a)
                    <tr>
                        <td style="{{ $td }};width:80px;color:#6b7280">{{ $a->code }}</td>
                        <td style="{{ $td }}">{{ $a->name }}</td>
                        <td style="{{ $td }};text-align:right"><input type="number" step="0.01" min="0" placeholder="Debit" wire:model.live.debounce.500ms="rows.{{ $a->id }}.debit" style="{{ $in }}"></td>
                        <td style="{{ $td }};text-align:right"><input type="number" step="0.01" min="0" placeholder="Credit" wire:model.live.debounce.500ms="rows.{{ $a->id }}.credit" style="{{ $in }}"></td>
                    </tr>
                @endforeach
            @endforeach
        </table>
    </div>
</div>
</x-filament-panels::page>
