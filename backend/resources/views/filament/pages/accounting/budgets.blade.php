<x-filament-panels::page>
@php
    $input = 'padding:6px 8px;border-radius:8px;border:1px solid rgba(127,127,127,.4);background:transparent';
    $cell = 'width:92px;padding:4px 6px;border-radius:6px;border:1px solid rgba(127,127,127,.3);background:transparent;text-align:right;font-variant-numeric:tabular-nums;font-size:12px';
    $th = 'text-align:right;padding:6px;font-size:11px;text-transform:uppercase;color:#6b7280;border-bottom:1px solid rgba(127,127,127,.25);white-space:nowrap';
    $td = 'padding:3px 6px;border-bottom:1px solid rgba(127,127,127,.1);font-size:13px';
    $type = null;
@endphp
<div style="display:flex;flex-direction:column;gap:14px">
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:end">
        <label style="font-size:13px">Financial year<br>
            <select wire:model.live="year" style="{{ $input }}">
                @foreach ($years as $y => $label)<option value="{{ $y }}">{{ $label }}</option>@endforeach
            </select>
        </label>
        @if ($canEdit)
            <x-filament::button wire:click="save" icon="heroicon-o-check">Save budget</x-filament::button>
        @endif
        <a href="{{ $reportUrl }}" style="font-size:13px;color:#D0211C;padding-bottom:8px">Budget vs actual →</a>
    </div>
    <div style="font-size:12px;color:#6b7280">Amounts per month, excl. VAT. Leave a cell empty for no budget. "→" copies the first month to the whole year.</div>

    <div style="border:1px solid rgba(127,127,127,.25);border-radius:12px;padding:10px;overflow-x:auto">
        <table style="border-collapse:collapse;min-width:100%">
            <thead><tr><th style="{{ $th }};text-align:left">Account</th>
                @foreach ($months as $m)<th style="{{ $th }}">{{ \Carbon\Carbon::parse($m.'-01')->format('M y') }}</th>@endforeach
                <th style="{{ $th }}">Year</th></tr></thead>
            <tbody>
            @foreach ($accounts as $a)
                @if ($type !== $a->type)
                    @php $type = $a->type; @endphp
                    <tr><td colspan="{{ count($months) + 2 }}" style="{{ $td }};font-weight:700;padding-top:12px">{{ $type === 'income' ? 'Income' : 'Expenses' }}</td></tr>
                @endif
                <tr>
                    <td style="{{ $td }};white-space:nowrap;max-width:280px;overflow:hidden;text-overflow:ellipsis">{{ $a->code }} · {{ $a->name }}
                        @if ($canEdit)<button type="button" wire:click="fillRow({{ $a->id }})" title="Copy the first month to every month" style="color:#D0211C;margin-left:4px">→</button>@endif
                    </td>
                    @foreach ($months as $m)
                        <td style="{{ $td }}"><input type="text" inputmode="decimal" wire:model.blur="grid.{{ $a->id }}.{{ $m }}" style="{{ $cell }}" @disabled(! $canEdit)></td>
                    @endforeach
                    <td style="{{ $td }};text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap;font-weight:700">
                        {{ number_format(collect($grid[$a->id] ?? [])->sum(fn ($v) => is_numeric($v) ? (float) $v : 0), 0, '.', ' ') }}
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
</x-filament-panels::page>
