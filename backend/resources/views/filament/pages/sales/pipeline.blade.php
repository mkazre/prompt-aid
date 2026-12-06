<x-filament-panels::page>
@php
    $money = fn ($v) => 'R '.number_format((float) $v, 0, '.', ' ');
    $edit = fn ($o) => \App\Filament\Resources\Sales\Opportunities\OpportunityResource::getUrl('edit', ['record' => $o->id]);
    $sel = 'border:1px solid rgba(127,127,127,.3);border-radius:8px;padding:6px 10px;background:transparent;font-size:14px';
@endphp
<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:4px">
    @if ($manager)
        <select wire:model.live="owner" style="{{ $sel }}">
            <option value="">Everyone's deals</option>
            <option value="me">My deals</option>
            @foreach ($reps as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
        </select>
    @endif
    <select wire:model.live="close" style="{{ $sel }}">
        <option value="">Any close date</option>
        @foreach (\App\Filament\Pages\Sales\PipelineBoardPage::CLOSE as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
    </select>
    <span style="font-size:14px;margin-left:auto;font-variant-numeric:tabular-nums">
        <b>{{ $count }}</b> open · <b>{{ $money($total) }}</b> pipeline · <b>{{ $money($weighted) }}</b> weighted
    </span>
</div>
<div style="font-size:13px;color:#6b7280;margin-bottom:4px">Drag a card to another column to change its stage. Win or lose a deal from the deal itself.</div>

<div x-data="{ dragging: null, over: null }" style="display:flex;gap:12px;overflow-x:auto;padding-bottom:12px;align-items:flex-start">
    @foreach ($columns as $col)
        @php $s = $col['stage']; $sum = $col['deals']->sum('amount'); $w = $col['deals']->sum(fn ($o) => $o->weighted()); @endphp
        <div style="flex:0 0 280px;background:rgba(127,127,127,.06);border-radius:14px;padding:10px;min-height:220px"
             x-on:dragover.prevent="over = {{ $s->id }}" x-on:dragleave="over = null"
             x-on:drop.prevent="over = null; if (dragging) { $wire.move(dragging, {{ $s->id }}); dragging = null }"
             x-bind:style="over === {{ $s->id }} ? 'outline:2px dashed {{ $s->color }};outline-offset:-2px' : ''">
            <div style="padding:2px 4px 8px;border-bottom:3px solid {{ $s->color }};margin-bottom:8px">
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <span style="font-weight:800;font-size:14px">{{ $s->name }} <span style="color:#6b7280;font-weight:600">· {{ $col['deals']->count() }}</span></span>
                    <span style="font-size:12px;color:#6b7280">{{ $s->probability }}%</span>
                </div>
                <div style="font-size:12px;color:#6b7280;font-variant-numeric:tabular-nums;margin-top:2px">{{ $money($sum) }} · weighted {{ $money($w) }}</div>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                @forelse ($col['deals'] as $o)
                    @php $mine = $manager || $o->owner_id === $me; @endphp
                    <div wire:key="opp-{{ $o->id }}" @if ($mine) draggable="true" x-on:dragstart="dragging = {{ $o->id }}" x-on:dragend="dragging = null" @endif
                         style="border:1px solid rgba(127,127,127,.18);border-radius:10px;padding:10px 12px;{{ $mine ? 'cursor:grab' : '' }}"
                         class="bg-white dark:bg-gray-900">
                        <a href="{{ $edit($o) }}" style="font-weight:700;font-size:14px;display:block">{{ $o->name }}</a>
                        <div style="font-size:12px;color:#6b7280">{{ $o->customer?->name }}</div>
                        <div style="display:flex;justify-content:space-between;gap:6px;margin-top:6px;font-size:12px">
                            <span style="{{ $o->isOverdue() ? 'color:#dc2626;font-weight:700' : 'color:#6b7280' }}">{{ $o->isOverdue() ? 'Overdue · ' : '' }}{{ $o->close_date?->format('j M') }}</span>
                            <span style="font-weight:700;font-variant-numeric:tabular-nums">{{ $money($o->amount) }}</span>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:6px;margin-top:4px;font-size:11px;color:#9ca3af">
                            <span>{{ $o->owner?->name ?? 'No owner' }}</span>
                            <span>{{ $o->daysInStage() }}d in stage</span>
                        </div>
                        @if (in_array($o->approval_status, ['needed', 'pending', 'rejected'], true))
                            <div style="margin-top:6px;font-size:11px;font-weight:700;color:{{ $o->approval_status === 'rejected' ? '#dc2626' : '#d97706' }}">
                                {{ \App\Models\Sales\Opportunity::APPROVALS[$o->approval_status] }}
                            </div>
                        @endif
                    </div>
                @empty
                    <div style="font-size:13px;color:#9ca3af;text-align:center;padding:16px 0">No deals</div>
                @endforelse
            </div>
        </div>
    @endforeach
</div>
</x-filament-panels::page>
