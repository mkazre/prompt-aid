<x-filament-panels::page>
@php
    $sub = 'font-size:12px;color:#71717a';
    $input = 'border:1px solid rgba(113,113,122,.35);border-radius:10px;padding:7px 10px;font-size:13px;background:transparent';
    $area = 'width:100%;border:1px solid rgba(113,113,122,.35);border-radius:12px;padding:9px 12px;font-size:14px;background:transparent;line-height:1.5';
    $label = 'font-size:13px;font-weight:600;display:block;margin-bottom:4px';
    $colors = ['draft' => '#64748b', 'submitted' => '#2563eb', 'returned' => '#d97706', 'reviewed' => '#047857'];
    $pill = fn ($s) => '<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11.5px;font-weight:600;background:'.($colors[$s] ?? '#64748b').'1f;color:'.($colors[$s] ?? '#64748b').'">'.e(\App\Models\Team\DailyReport::STATUSES[$s] ?? $s).'</span>';
@endphp
<div style="display:grid;grid-template-columns:minmax(0,1fr) minmax(260px,340px);gap:18px;align-items:start" class="pa-report-grid">
    <div style="display:flex;flex-direction:column;gap:16px">
        <div style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
            <label style="{{ $sub }}">Day<br><input type="date" wire:model.live="date" min="{{ $min }}" max="{{ now()->toDateString() }}" style="{{ $input }}"></label>
            @if ($report)<div style="padding-bottom:6px">{!! $pill($report->status) !!}@if ($report->is_late) <span style="font-size:12px;color:#b45309;font-weight:600">· submitted late</span>@endif</div>@endif
        </div>

        @if ($report && $report->status === 'returned')
            <div style="padding:12px 14px;border-radius:12px;background:rgba(217,119,6,.10);color:#92400e;font-size:13.5px">
                <b>{{ $report->reviewer?->name ?? 'Your manager' }} asked for more:</b> {{ $report->review_note }}
            </div>
        @elseif ($report && $report->status === 'reviewed' && $report->review_note)
            <div style="padding:12px 14px;border-radius:12px;background:rgba(4,120,87,.08);color:#065f46;font-size:13.5px">
                <b>{{ $report->reviewer?->name }}:</b> {{ $report->review_note }}
            </div>
        @endif

        <div class="pa-chart-card" style="display:flex;flex-direction:column;gap:14px">
            @foreach ([
                'achievements' => ['What did you achieve today?', 'Practices visited, who you met, what was agreed, applications collected…'],
                'challenges' => ['What got in the way? (optional)', 'Closed practices, documents missing, transport problems…'],
                'plan_tomorrow' => ['Plan for tomorrow (optional)', 'Follow-ups and visits planned'],
                'support_needed' => ['Support you need (optional)', 'From your head of department or management'],
            ] as $field => [$q, $hint])
                <div>
                    <label style="{{ $label }}">{{ $q }}</label>
                    <textarea wire:model="{{ $field }}" rows="{{ $field === 'achievements' ? 5 : 3 }}" maxlength="5000" placeholder="{{ $hint }}" @disabled($locked) style="{{ $area }}"></textarea>
                    @error($field)<div style="color:#dc2626;font-size:12.5px;margin-top:3px">{{ $message }}</div>@enderror
                </div>
            @endforeach
            <div style="{{ $sub }}">Do not include patient health information or ID numbers.</div>
            @if (! $locked)
                <div style="display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap">
                    <x-filament::button color="gray" wire:click="save(false)">Save draft</x-filament::button>
                    <x-filament::button icon="heroicon-o-paper-airplane" wire:click="save(true)" wire:confirm="Submit the report for {{ $day->format('D j M') }}? You can't change it afterwards unless it is returned.">Submit report</x-filament::button>
                </div>
            @else
                <div style="{{ $sub }}">Submitted {{ $report->submitted_at?->format('D j M H:i') }}. It can be changed only if your manager returns it.</div>
            @endif
        </div>
    </div>

    <div style="display:flex;flex-direction:column;gap:16px">
        <div class="pa-chart-card">
            <div class="pa-chart-head"><div><div class="pa-chart-title">{{ $day->isToday() ? 'Today' : $day->format('D j M') }} in the system</div>
                <div class="pa-chart-sub">{{ $locked ? 'As it was when you submitted' : 'Added to your report when you submit' }} · due {{ $deadline->format('H:i') }}</div></div></div>
            @foreach ($metrics as [$k, $v])
                <div style="display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px">
                    <span style="color:#71717a">{{ $k }}</span><span style="font-weight:600;text-align:right">{{ $v }}</span></div>
            @endforeach
        </div>
        <div class="pa-chart-card">
            <div class="pa-chart-head"><div><div class="pa-chart-title">My recent reports</div></div></div>
            @forelse ($history as $h)
                <button type="button" wire:click="$set('date', '{{ $h->report_date->toDateString() }}')" style="display:flex;width:100%;justify-content:space-between;gap:8px;padding:7px 0;border:0;border-bottom:1px solid rgba(113,113,122,.12);background:none;cursor:pointer;font-size:13px;text-align:left">
                    <span>{{ $h->report_date->format('D j M') }}@if ($h->is_late) <span style="color:#b45309">· late</span>@endif</span>{!! $pill($h->status) !!}
                </button>
            @empty
                <div style="{{ $sub }}">None yet.</div>
            @endforelse
        </div>
    </div>
</div>
<style>@media (max-width: 1000px) { .pa-report-grid { grid-template-columns: 1fr !important; } }</style>
</x-filament-panels::page>
