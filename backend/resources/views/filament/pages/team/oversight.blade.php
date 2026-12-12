<x-filament-panels::page>
@php
    $th = 'text-align:left;font-size:12px;font-weight:600;color:#71717a;padding:8px 10px;border-bottom:1px solid rgba(113,113,122,.2);white-space:nowrap';
    $td = 'padding:9px 10px;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px;vertical-align:top';
    $sub = 'font-size:12px;color:#71717a';
    $pill = fn ($text, $c) => '<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11.5px;font-weight:600;background:'.$c.'1f;color:'.$c.'">'.e($text).'</span>';
    $colors = ['open' => '#dc2626', 'actioned' => '#047857', 'dismissed' => '#64748b'];
@endphp
<div style="display:flex;flex-direction:column;gap:18px">
    @if ($chat)
        <div class="pa-chart-card" style="border:2px solid rgba(245,158,11,.45)">
            <div class="pa-chart-head" style="display:flex;justify-content:space-between;gap:12px;align-items:start">
                <div><div class="pa-chart-title">Reviewing: {{ $chat->label() }}</div>
                    <div class="pa-chart-sub">Read-only. Your review is logged. It stays open for {{ \App\Services\Team\TeamChat::REVIEW_HOURS }} hours.</div></div>
                <x-filament::button color="gray" size="sm" wire:click="close">Close</x-filament::button>
            </div>
            <div style="max-height:60vh;overflow-y:auto;display:flex;flex-direction:column;gap:8px;padding-top:6px">
                @forelse ($messages as $m)
                    <div wire:key="rv-{{ $m->id }}" style="padding:8px 12px;border-radius:12px;{{ $focus === $m->id ? 'background:rgba(220,38,38,.08);border:1px solid rgba(220,38,38,.35)' : 'background:rgba(113,113,122,.07)' }}">
                        <div style="{{ $sub }}"><b style="color:inherit">{{ $m->user?->name ?? 'System' }}</b> · {{ $m->created_at->format('j M Y H:i') }}
                            @if ($m->isRemoved()) · <i>removed by the sender {{ $m->removed_at->format('j M H:i') }}</i>@endif
                            @if ($m->flags->isNotEmpty()) · {!! $pill('Reported '.$m->flags->count().'×', '#dc2626') !!}@endif</div>
                        <div style="font-size:14px;white-space:pre-wrap;word-break:break-word;margin-top:2px">{{ $m->body }}</div>
                        @if ($m->file_path)<a href="{{ route('team.file', $m->id) }}" target="_blank" rel="noopener" style="font-size:13px;font-weight:600;color:#2563eb">📎 {{ $m->original_name }}</a>@endif
                    </div>
                @empty
                    <div style="{{ $sub }}">No messages.</div>
                @endforelse
            </div>
        </div>
    @endif

    <div class="pa-chart-card">
        <div class="pa-chart-head"><div><div class="pa-chart-title">Reported messages</div><div class="pa-chart-sub">Opening a report shows the chat around it and is logged as a review</div></div></div>
        <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Reported</th><th style="{{ $th }}">Reason</th><th style="{{ $th }}">Chat</th><th style="{{ $th }}">Status</th><th style="{{ $th }}"></th></tr></thead>
            <tbody>
            @forelse ($flags as $f)
                <tr wire:key="flag-{{ $f->id }}">
                    <td style="{{ $td }}">{{ $f->created_at->format('j M H:i') }}<div style="{{ $sub }}">by {{ $f->user?->name }} · message from {{ $f->message?->user?->name ?? '—' }}</div></td>
                    <td style="{{ $td }}">{{ \App\Models\Team\Flag::REASONS[$f->reason] ?? $f->reason }}@if ($f->note)<div style="{{ $sub }}">“{{ $f->note }}”</div>@endif</td>
                    <td style="{{ $td }}">{{ $f->message?->conversation?->label() }}</td>
                    <td style="{{ $td }}">{!! $pill(\App\Models\Team\Flag::STATUSES[$f->status] ?? $f->status, $colors[$f->status] ?? '#64748b') !!}
                        @if ($f->reviewed_at)<div style="{{ $sub }}">{{ $f->reviewer?->name }}, {{ $f->reviewed_at->format('j M') }}: {{ $f->outcome_note }}</div>@endif</td>
                    <td style="{{ $td }};white-space:nowrap;text-align:right">
                        <x-filament::button size="xs" color="gray" wire:click="openFlag({{ $f->id }})">Open</x-filament::button>
                        @if ($f->status === 'open')
                            <x-filament::button size="xs" color="success" wire:click="mountAction('closeReport', { flag: {{ $f->id }} })">Close</x-filament::button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" style="{{ $td }};color:#71717a">No messages have been reported.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div class="pa-chart-card">
        <div class="pa-chart-head"><div><div class="pa-chart-title">Team chats</div><div class="pa-chart-sub">Who talks in which chat; the messages stay hidden until you review with a reason. Kept for {{ number_format($retention) }} days.</div></div></div>
        <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Chat</th><th style="{{ $th }}">Type</th><th style="{{ $th }};text-align:right">Messages</th><th style="{{ $th }}">Last message</th><th style="{{ $th }}"></th></tr></thead>
            <tbody>
            @forelse ($chats as $c)
                <tr wire:key="chat-{{ $c->id }}">
                    <td style="{{ $td }};font-weight:600">{{ $c->label() }}</td>
                    <td style="{{ $td }}">{{ \App\Models\Team\Conversation::TYPES[$c->type] ?? $c->type }}</td>
                    <td style="{{ $td }};text-align:right">{{ $c->messages_count }}</td>
                    <td style="{{ $td }}">{{ $c->last_message_at?->format('j M Y H:i') }}</td>
                    <td style="{{ $td }};text-align:right"><x-filament::button size="xs" color="gray" icon="heroicon-o-eye" wire:click="mountAction('review', { chat: {{ $c->id }} })">Review</x-filament::button></td>
                </tr>
            @empty
                <tr><td colspan="5" style="{{ $td }};color:#71717a">No team chats yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div class="pa-chart-card">
        <div class="pa-chart-head"><div><div class="pa-chart-title">Review log</div><div class="pa-chart-sub">Latest entries. The full record is under Users & access → Audit Trail and cannot be changed.</div></div></div>
        @forelse ($log as $l)
            <div style="padding:7px 0;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px">
                <b>{{ $l->user?->name ?? 'System' }}</b> · {{ $l->created_at->format('j M Y H:i') }} ·
                {{ ['reviewed' => 'reviewed', 'flag-resolved' => 'closed a report on', 'retention-changed' => 'changed retention'][$l->event] ?? $l->event }}
                {{ $l->new_values['chat'] ?? ($l->event === 'flag-resolved' ? 'a team chat' : '') }}
                @if ($l->event === 'flag-resolved' && ! empty($l->new_values['status']))<div style="{{ $sub }}">{{ (\App\Models\Team\Flag::STATUSES[$l->new_values['status']] ?? $l->new_values['status']).(! empty($l->new_values['note']) ? ': '.$l->new_values['note'] : '') }}</div>@endif
                @if (! empty($l->new_values['reason']))<div style="{{ $sub }}">Reason: {{ $l->new_values['reason'] }}</div>@endif
                @if (! empty($l->new_values['days']))<div style="{{ $sub }}">{{ $l->new_values['days'] }} days</div>@endif
            </div>
        @empty
            <div style="{{ $sub }}">No reviews yet.</div>
        @endforelse
    </div>
</div>
</x-filament-panels::page>
