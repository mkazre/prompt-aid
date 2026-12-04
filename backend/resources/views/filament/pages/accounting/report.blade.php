<x-filament-panels::page>
@php
    $input = 'height:38px;padding:0 10px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent;font-size:13px;min-width:150px';
    $lab = 'display:flex;flex-direction:column;gap:4px;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:#6b7280';
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;padding:14px 16px;border:1px solid rgba(127,127,127,.18);border-radius:14px">
        <label style="{{ $lab }}">Period
            <select wire:model.live="period" style="{{ $input }}">
                @foreach ($presets as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
            </select>
        </label>
        @if ($isPeriod)
            <label style="{{ $lab }}">From<input type="date" wire:model.live.debounce.700ms="from" style="{{ $input }}"></label>
        @endif
        <label style="{{ $lab }}">{{ $isPeriod ? 'To' : 'As at' }}<input type="date" wire:model.live.debounce.700ms="to" style="{{ $input }}"></label>
        @if ($filters['compare'])
            <label style="{{ $lab }}">Compare with
                <select wire:model.live="compare" style="{{ $input }}">@foreach ($filters['compare'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            </label>
        @endif
        @if ($filters['mode'])
            <label style="{{ $lab }}">Layout
                <select wire:model.live="mode" style="{{ $input }}">@foreach ($filters['mode'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            </label>
        @endif
        @if ($filters['account'])
            <label style="{{ $lab }}">Account
                <select wire:model.live="account" style="{{ $input }};min-width:240px">
                    <option value="">{{ $report === 'ledger' ? 'Choose an account…' : 'All accounts' }}</option>
                    @foreach ($filters['account'] as $id => $l)<option value="{{ $id }}">{{ $l }}</option>@endforeach
                </select>
            </label>
        @endif
        @if ($filters['type'])
            <label style="{{ $lab }}">Type
                <select wire:model.live="type" style="{{ $input }}">@foreach ($filters['type'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            </label>
        @endif
        @if ($filters['contact'])
            <label style="{{ $lab }}">Contact
                <select wire:model.live="contact" style="{{ $input }};min-width:200px">
                    <option value="">All contacts</option>
                    @foreach ($filters['contact'] as $id => $l)<option value="{{ $id }}">{{ $l }}</option>@endforeach
                </select>
            </label>
        @endif
        @if ($filters['costCentre'])
            <label style="{{ $lab }}">Cost centre
                <select wire:model.live="costCentre" style="{{ $input }}">@foreach ($filters['costCentre'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            </label>
        @endif
        @if ($filters['source'])
            <label style="{{ $lab }}">Source
                <select wire:model.live="source" style="{{ $input }}">@foreach ($filters['source'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            </label>
        @endif
        <div style="margin-left:auto;display:flex;gap:8px">
            <x-filament::button wire:click="downloadCsv" icon="heroicon-o-arrow-down-tray" color="gray" size="sm">Excel / CSV</x-filament::button>
            <x-filament::button tag="a" :href="$printUrl" target="_blank" icon="heroicon-o-printer" color="gray" size="sm">Print / PDF</x-filament::button>
        </div>
    </div>

    <div style="border:1px solid rgba(127,127,127,.18);border-radius:16px;padding:22px 24px;overflow-x:auto" wire:loading.class="opacity-50">
        <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px;align-items:baseline;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid rgba(127,127,127,.15)">
            <div>
                <div style="font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#D0211C">Prompt Aid</div>
                <div style="font-weight:800;font-size:19px">{{ $this->getTitle() }}</div>
            </div>
            <div style="font-size:13px;color:#6b7280">{{ $rangeLabel }}</div>
        </div>
        @include('accounting.reports.body', ['report' => $report, 'data' => $data, 'ledgerUrl' => $ledgerUrl])
    </div>
</div>
</x-filament-panels::page>
