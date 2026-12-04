<x-filament-panels::page>
@php
    $money = fn ($v) => 'R '.number_format((float) $v, 0, '.', ' ');
    $listUrl = \App\Filament\Resources\Crm\Leads\LeadResource::getUrl('index');
@endphp
<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:4px">
    <select wire:model.live="owner" style="border:1px solid rgba(127,127,127,.3);border-radius:8px;padding:6px 10px;background:transparent;font-size:14px">
        <option value="">Everyone's leads</option>
        <option value="me">My leads</option>
        @foreach ($staff as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
    </select>
    <select wire:model.live="segment" style="border:1px solid rgba(127,127,127,.3);border-radius:8px;padding:6px 10px;background:transparent;font-size:14px">
        <option value="">All types of business</option>
        @foreach (\App\Services\Crm\Crm::SEGMENTS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
    </select>
    @if ($canMove)<span style="font-size:13px;color:#6b7280">Drag a card to another column to change its stage.</span>@endif
</div>

<div x-data="{ dragging: null, over: null }" style="display:flex;gap:12px;overflow-x:auto;padding-bottom:12px;align-items:flex-start">
    @foreach ($columns as $col)
        @php $s = $col['status']; $value = $col['leads']->sum('value'); @endphp
        <div style="flex:0 0 280px;background:rgba(127,127,127,.06);border-radius:14px;padding:10px;min-height:200px"
             x-on:dragover.prevent="over = {{ $s->id }}" x-on:dragleave="over = null"
             x-on:drop.prevent="over = null; if (dragging) { $wire.move(dragging, {{ $s->id }}, null); dragging = null }"
             x-bind:style="over === {{ $s->id }} ? 'outline:2px dashed {{ $s->color }};outline-offset:-2px' : ''">
            <div style="display:flex;justify-content:space-between;align-items:center;padding:2px 4px 8px;border-bottom:3px solid {{ $s->color }};margin-bottom:8px">
                <span style="font-weight:800;font-size:14px">{{ $s->name }} <span style="color:#6b7280;font-weight:600">· {{ $col['leads']->count() }}</span></span>
                <span style="font-size:12px;color:#6b7280;font-variant-numeric:tabular-nums">{{ $value ? $money($value) : '' }}</span>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                @forelse ($col['leads'] as $l)
                    <div wire:key="lead-{{ $l->id }}" @if ($canMove) draggable="true" x-on:dragstart="dragging = {{ $l->id }}" x-on:dragend="dragging = null"
                         x-on:drop.prevent.stop="over = null; if (dragging && dragging !== {{ $l->id }}) { $wire.move(dragging, {{ $s->id }}, {{ $l->id }}); dragging = null }" @endif
                         style="border:1px solid rgba(127,127,127,.18);border-radius:10px;padding:10px 12px;{{ $canMove ? 'cursor:grab' : '' }}"
                         class="bg-white dark:bg-gray-900">
                        <a href="{{ $listUrl }}?search={{ urlencode($l->reference) }}&filters[state][value]=open" style="font-weight:700;font-size:14px;display:block">{{ $l->company ?: $l->name }}</a>
                        @if ($l->company)<div style="font-size:12px;color:#6b7280">{{ $l->name }}{{ $l->title ? ' · '.$l->title : '' }}</div>@endif
                        <div style="display:flex;justify-content:space-between;gap:6px;margin-top:6px;font-size:12px;color:#6b7280">
                            <span>{{ $l->segment ? (\App\Services\Crm\Crm::SEGMENTS[$l->segment] ?? '') : ($l->source?->name ?? '') }}</span>
                            @if ($l->value)<span style="font-weight:700;color:inherit;font-variant-numeric:tabular-nums">{{ $money($l->value) }}</span>@endif
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:6px;margin-top:4px;font-size:11px;color:#9ca3af">
                            <span>{{ $l->assignee?->name ?? 'Unassigned' }}</span>
                            <span title="Last contact">{{ $l->last_contacted_at ? $l->last_contacted_at->diffForHumans(short: true) : 'not contacted' }}</span>
                        </div>
                    </div>
                @empty
                    <div style="font-size:13px;color:#9ca3af;text-align:center;padding:16px 0">No leads</div>
                @endforelse
            </div>
        </div>
    @endforeach
</div>
@if ($unstaged->isNotEmpty())
    <div style="font-size:13px;color:#6b7280">{{ $unstaged->count() }} open lead(s) have no stage; set one on the <a href="{{ $listUrl }}" style="color:#D0211C">list</a>.</div>
@endif
</x-filament-panels::page>
