<x-filament-panels::page>
@php
    $s = \App\Filament\Pages\Payroll\PayrollPage::styles();
    $tabOn = 'padding:8px 14px;border-radius:10px;font-size:13px;font-weight:700;background:#D0211C;color:#fff;border:1px solid #D0211C;cursor:pointer';
    $tabOff = 'padding:8px 14px;border-radius:10px;font-size:13px;font-weight:600;background:transparent;border:1px solid rgba(127,127,127,.3);cursor:pointer';
    $fmt = function ($v, $kind) {
        if ($v === null || $v === '') { return '—'; }
        return match ($kind) { 'money' => \App\Services\Crm\Crm::money($v), 'pct' => $v.'%', 'num' => is_float($v) ? number_format($v, 1) : number_format((int) $v), default => $v };
    };
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div role="tablist" aria-label="Report" style="display:flex;flex-wrap:wrap;gap:8px">
        @foreach ($reports as $key => $label)
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')" style="{{ $tab === $key ? $tabOn : $tabOff }}">{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab !== 'credentials')
        <div style="{{ $s['bar'] }}">
            <label style="{{ $s['flab'] }}">Period
                <select wire:model.live="period" style="{{ $s['input'] }}">
                    @foreach ($periods as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                </select>
            </label>
            @if ($period === 'custom')
                <label style="{{ $s['flab'] }}">From <input type="date" wire:model.live.debounce.600ms="from" style="{{ $s['input'] }}"></label>
                <label style="{{ $s['flab'] }}">To <input type="date" wire:model.live.debounce.600ms="to" style="{{ $s['input'] }}"></label>
            @endif
            <div style="font-size:13px;color:#6b7280;padding-bottom:9px">{{ $rangeLabel }}</div>
        </div>
    @else
        <div style="font-size:13px;color:#6b7280">As of today. Required documents per kind of customer are set in CRM setup → Settings.</div>
    @endif

    <div wire:loading.delay style="font-size:13px;color:#6b7280">Updating…</div>

    @if (empty($r['summary']))
        <div style="{{ $s['panel'] }}">This report needs the latest database update.</div>
    @else
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
            @foreach ($r['summary'] as $item)
                <div style="{{ $s['card'] }}">
                    <div style="{{ $s['lab'] }}">{{ $item[0] }}</div>
                    <div style="{{ $s['val'] }};font-size:24px">{{ $item[1] }}</div>
                    @if (! empty($item[2]))<div style="font-size:12px;color:#6b7280">{{ $item[2] }}</div>@endif
                </div>
            @endforeach
        </div>

        @foreach ($r['tables'] as $t)
            <div style="{{ $s['panel'] }}">
                <div style="font-weight:800;margin-bottom:10px">{{ $t['title'] }}</div>
                @if (empty($t['rows']))
                    <div style="font-size:13px;color:#6b7280">Nothing in this period.</div>
                @else
                    <table style="width:100%;border-collapse:collapse">
                        <thead><tr>
                            @foreach ($t['columns'] as [$label, $kind])<th scope="col" style="{{ $kind === 'text' ? $s['th'] : $s['thr'] }}">{{ $label }}</th>@endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($t['rows'] as $row)
                                <tr>
                                    @foreach ($t['columns'] as $key => [$label, $kind])<td style="{{ $kind === 'text' ? $s['td'] : $s['tr'] }}">{{ $fmt($row[$key] ?? null, $kind) }}</td>@endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endforeach
    @endif
</div>
</x-filament-panels::page>
