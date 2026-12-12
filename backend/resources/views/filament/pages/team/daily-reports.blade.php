<x-filament-panels::page>
@php
    $sub = 'font-size:12px;color:#71717a';
    $input = 'border:1px solid rgba(113,113,122,.35);border-radius:10px;padding:7px 10px;font-size:13px;background:transparent';
    $colors = ['draft' => '#64748b', 'submitted' => '#2563eb', 'returned' => '#d97706', 'reviewed' => '#047857'];
    $pill = fn ($s) => '<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11.5px;font-weight:600;background:'.($colors[$s] ?? '#64748b').'1f;color:'.($colors[$s] ?? '#64748b').'">'.e(\App\Models\Team\DailyReport::STATUSES[$s] ?? $s).'</span>';
    $block = fn ($title, $text) => $text ? '<div style="margin-top:8px"><div style="font-size:12px;font-weight:700;color:#71717a;text-transform:uppercase;letter-spacing:.03em">'.e($title).'</div><div style="font-size:14px;line-height:1.5;white-space:pre-wrap">'.e($text).'</div></div>' : '';
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
        <label style="{{ $sub }}">Day<br><input type="date" wire:model.live="date" max="{{ now()->toDateString() }}" style="{{ $input }}" @disabled($show === 'waiting')></label>
        <label style="{{ $sub }}">Show<br>
            <select wire:model.live="show" style="{{ $input }}">
                <option value="all">That day</option>
                <option value="waiting">Waiting for sign-off ({{ $waitingCount }})</option>
            </select></label>
    </div>

    @if ($missing->isNotEmpty())
        <div style="padding:12px 14px;border-radius:12px;background:rgba(220,38,38,.07);color:#991b1b;font-size:13.5px">
            <b>No report yet</b> from {{ $missing->pluck('name')->implode(', ') }} (on duty {{ $day->isToday() ? 'today' : $day->format('D j M') }}).
            @if ($drafts->isNotEmpty())<span style="color:#71717a"> Drafts started: {{ $drafts->pluck('user.name')->implode(', ') }}.</span>@endif
        </div>
    @endif

    @forelse ($reports as $r)
        @php $metrics = \App\Services\Team\DailyReportService::describe($r->metrics); @endphp
        <div class="pa-chart-card" wire:key="rep-{{ $r->id }}">
            <div style="display:flex;justify-content:space-between;gap:12px;align-items:start;flex-wrap:wrap">
                <div>
                    <div style="font-size:15px;font-weight:700">{{ $r->user?->name }} <span style="{{ $sub }};font-weight:400">· {{ $r->report_date->format('D j M') }}</span></div>
                    <div style="margin-top:3px">{!! $pill($r->status) !!}
                        <span style="{{ $sub }}">submitted {{ $r->submitted_at?->format('H:i') }}@if ($r->is_late) · <b style="color:#b45309">late</b>@endif
                        @if ($r->reviewed_at) · {{ $r->status === 'returned' ? 'returned' : 'signed off' }} by {{ $r->reviewer?->name }}@endif</span></div>
                </div>
                @if ($r->user_id !== $me->id && in_array($r->status, ['submitted'], true))
                    <div style="display:flex;gap:8px">
                        <x-filament::button size="sm" color="warning" wire:click="mountAction('return', { report: {{ $r->id }} })">Return</x-filament::button>
                        <x-filament::button size="sm" color="success" icon="heroicon-o-check" wire:click="mountAction('review', { report: {{ $r->id }} })">Sign off</x-filament::button>
                    </div>
                @endif
            </div>
            <div style="display:grid;grid-template-columns:minmax(0,1.6fr) minmax(220px,1fr);gap:18px;margin-top:6px" class="pa-report-grid">
                <div>
                    {!! $block('Achieved', $r->achievements) !!}
                    {!! $block('Challenges', $r->challenges) !!}
                    {!! $block('Tomorrow', $r->plan_tomorrow) !!}
                    {!! $block('Support needed', $r->support_needed) !!}
                    @if ($r->review_note)<div style="margin-top:10px;padding:8px 12px;border-radius:10px;background:rgba(113,113,122,.08);font-size:13px"><b>{{ $r->reviewer?->name }}:</b> {{ $r->review_note }}</div>@endif
                </div>
                <div style="border-left:1px solid rgba(113,113,122,.15);padding-left:14px">
                    @foreach ($metrics as [$k, $v])
                        <div style="display:flex;justify-content:space-between;gap:8px;padding:5px 0;font-size:12.5px"><span style="color:#71717a">{{ $k }}</span><span style="font-weight:600;text-align:right">{{ $v }}</span></div>
                    @endforeach
                </div>
            </div>
        </div>
    @empty
        <div class="pa-chart-card" style="{{ $sub }}">{{ $show === 'waiting' ? 'Nothing is waiting for sign-off.' : 'No reports for this day.' }}</div>
    @endforelse
</div>
<style>@media (max-width: 900px) { .pa-report-grid { grid-template-columns: 1fr !important; } }</style>
</x-filament-panels::page>
