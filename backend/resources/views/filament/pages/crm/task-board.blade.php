<x-filament-panels::page>
@php
    $sel = 'border:1px solid rgba(127,127,127,.3);border-radius:8px;padding:6px 10px;background:transparent;font-size:14px';
    $prio = ['urgent' => '#dc2626', 'high' => '#d97706', 'normal' => null, 'low' => null];
@endphp
<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:4px">
    <select wire:model.live="assignee" style="{{ $sel }}">
        <option value="me">My tasks</option>
        <option value="">Everyone's tasks</option>
        @foreach ($staff as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
    </select>
    <select wire:model.live="project" style="{{ $sel }}">
        <option value="">All projects</option>
        @foreach ($projects as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
    </select>
    <span style="font-size:13px;color:#6b7280">Drag a card to change its status. Done shows the last 14 days.</span>
</div>

<div x-data="{ dragging: null, over: null }" style="display:flex;gap:12px;overflow-x:auto;padding-bottom:12px;align-items:flex-start">
    @foreach ($columns as $col)
        <div style="flex:1 0 260px;background:rgba(127,127,127,.06);border-radius:14px;padding:10px;min-height:220px"
             x-on:dragover.prevent="over = '{{ $col['key'] }}'" x-on:dragleave="over = null"
             x-on:drop.prevent="over = null; if (dragging) { $wire.move(dragging, '{{ $col['key'] }}', null); dragging = null }"
             x-bind:style="over === '{{ $col['key'] }}' ? 'outline:2px dashed {{ $col['color'] }};outline-offset:-2px' : ''">
            <div style="display:flex;justify-content:space-between;align-items:center;padding:2px 4px 8px;border-bottom:3px solid {{ $col['color'] }};margin-bottom:8px">
                <span style="font-weight:800;font-size:14px">{{ $col['label'] }} <span style="color:#6b7280;font-weight:600">· {{ $col['tasks']->count() }}</span></span>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                @forelse ($col['tasks'] as $t)
                    @php $can = $movable->has($t->id); @endphp
                    <div wire:key="task-{{ $t->id }}" @if ($can) draggable="true" x-on:dragstart="dragging = {{ $t->id }}" x-on:dragend="dragging = null"
                         x-on:drop.prevent.stop="over = null; if (dragging && dragging !== {{ $t->id }}) { $wire.move(dragging, '{{ $col['key'] }}', {{ $t->id }}); dragging = null }" @endif
                         style="border:1px solid rgba(127,127,127,.18);border-radius:10px;padding:10px 12px;{{ $can ? 'cursor:grab' : 'opacity:.85' }};{{ $prio[$t->priority] ?? null ? 'border-left:4px solid '.$prio[$t->priority] : '' }}"
                         class="bg-white dark:bg-gray-900">
                        <a href="{{ \App\Filament\Resources\Crm\Tasks\TaskResource::getUrl('index') }}?search={{ urlencode($t->title) }}&filters[mine][isActive]=0" style="font-weight:700;font-size:14px;display:block{{ $t->isDone() ? ';text-decoration:line-through;color:#6b7280' : '' }}">{{ $t->title }}</a>
                        <div style="font-size:12px;color:#6b7280">{{ $t->context() }}</div>
                        <div style="display:flex;justify-content:space-between;gap:6px;margin-top:6px;font-size:11px;color:#9ca3af">
                            <span>{{ $t->assignee?->name ?? 'Unassigned' }}</span>
                            @if ($t->due_date)
                                <span style="{{ $t->isOverdue() ? 'color:#dc2626;font-weight:700' : '' }}">{{ $t->isOverdue() ? '⚠ ' : '' }}{{ $t->due_date->format('j M') }}</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <div style="font-size:13px;color:#9ca3af;text-align:center;padding:16px 0">No tasks</div>
                @endforelse
            </div>
        </div>
    @endforeach
</div>
</x-filament-panels::page>
