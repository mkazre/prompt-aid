<x-filament-panels::page>
@php
    $sub = 'font-size:12px;color:#71717a';
    $when = fn ($t) => $t ? ($t->isToday() ? $t->format('H:i') : ($t->isYesterday() ? 'Yesterday '.$t->format('H:i') : $t->format('j M H:i'))) : '';
@endphp
<div class="pa-chat" style="display:grid;grid-template-columns:minmax(220px,300px) 1fr;gap:16px;align-items:start">
    {{-- Conversations --}}
    <div class="pa-chart-card" style="padding:10px">
        @if ($announcements > 0)
            <a href="{{ \App\Filament\Pages\Team\AnnouncementsPage::getUrl() }}" style="display:block;margin:4px 4px 10px;padding:9px 12px;border-radius:12px;background:rgba(245,158,11,.12);color:#b45309;font-size:13px;font-weight:600;text-decoration:none">
                📣 {{ $announcements }} new announcement{{ $announcements === 1 ? '' : 's' }}
            </a>
        @endif
        @forelse ($list as $c)
            <button type="button" wire:click="open({{ $c->id }})" wire:key="conv-{{ $c->id }}"
                    style="display:flex;width:100%;text-align:left;gap:10px;align-items:center;padding:10px 12px;border-radius:12px;border:0;cursor:pointer;{{ $chat && $chat->id === $c->id ? 'background:rgba(37,99,235,.10)' : 'background:transparent' }}">
                <span style="flex:none;width:34px;height:34px;border-radius:50%;display:grid;place-items:center;font-size:13px;font-weight:700;color:#fff;background:{{ $c->type === 'department' ? 'linear-gradient(135deg,#7c3aed,#c4b5fd)' : 'linear-gradient(135deg,#2563eb,#60a5fa)' }}">
                    {{ $c->type === 'department' ? '#' : mb_strtoupper(mb_substr($c->titleFor($me), 0, 1)) }}
                </span>
                <span style="flex:1;min-width:0">
                    <span style="display:block;font-size:13.5px;font-weight:{{ $c->unread ? 700 : 600 }};white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $c->titleFor($me) }}</span>
                    <span style="display:block;{{ $sub }}">{{ $c->type === 'department' ? 'Department chat' : 'Direct' }}{{ $c->last_message_at ? ' · '.$when($c->last_message_at) : '' }}</span>
                </span>
                @if ($c->unread)
                    <span style="flex:none;min-width:22px;height:22px;padding:0 6px;border-radius:11px;background:#d0211c;color:#fff;font-size:12px;font-weight:700;display:grid;place-items:center">{{ $c->unread }}</span>
                @endif
            </button>
        @empty
            <div style="{{ $sub }};padding:12px">No chats yet. Use "New message" to write to a colleague. Department chats appear once you are added to a department.</div>
        @endforelse
    </div>

    {{-- Thread --}}
    <div class="pa-chart-card" style="padding:0;overflow:hidden;display:flex;flex-direction:column;min-height:520px">
        @if ($chat)
            <div style="padding:14px 18px;border-bottom:1px solid rgba(113,113,122,.15)">
                <div style="font-size:15px;font-weight:700">{{ $chat->titleFor($me) }}</div>
                <div style="{{ $sub }}">{{ $chat->users->pluck('name')->implode(', ') }}</div>
            </div>
            <div style="padding:8px 18px;background:rgba(245,158,11,.10);color:#92400e;font-size:12px;line-height:1.45">🔒 {{ $policy }}</div>
            <div wire:poll.8s="refresh" x-data x-init="$el.scrollTop = $el.scrollHeight" x-on:team-chat-sent.window="$nextTick(() => $el.scrollTop = $el.scrollHeight)"
                 style="flex:1;overflow-y:auto;max-height:56vh;padding:16px 18px;display:flex;flex-direction:column;gap:10px">
                @forelse ($messages as $m)
                    @php $mine = $m->user_id === $me->id; @endphp
                    <div wire:key="msg-{{ $m->id }}" style="display:flex;flex-direction:column;align-items:{{ $mine ? 'flex-end' : 'flex-start' }}">
                        <div style="{{ $sub }};margin:0 4px 2px">{{ $mine ? 'You' : ($m->user?->name ?? 'System') }} · {{ $when($m->created_at) }}</div>
                        @if ($m->isRemoved())
                            <div style="padding:8px 12px;border-radius:14px;font-size:13px;font-style:italic;color:#71717a;border:1px dashed rgba(113,113,122,.35)">Message removed</div>
                        @else
                            <div style="max-width:78%;padding:9px 13px;border-radius:16px;font-size:14px;line-height:1.45;white-space:pre-wrap;word-break:break-word;{{ $mine ? 'background:linear-gradient(135deg,#2563eb,#3b82f6);color:#fff;border-bottom-right-radius:4px' : 'background:rgba(113,113,122,.12);border-bottom-left-radius:4px' }}">@if ($m->body){{ $m->body }}@endif @if ($m->file_path)<a href="{{ route('team.file', $m->id) }}" target="_blank" rel="noopener" style="display:inline-flex;gap:6px;align-items:center;margin-top:{{ $m->body ? '6px' : '0' }};font-weight:600;color:inherit;text-decoration:underline">📎 {{ $m->original_name }}</a>@endif</div>
                            <div style="display:flex;gap:10px;margin:2px 6px 0;font-size:11.5px">
                                @if ($mine && $m->created_at->gt(now()->subDay()))
                                    <button type="button" wire:click="removeMessage({{ $m->id }})" wire:confirm="Remove this message? It will show as removed for everyone." style="color:#71717a;background:none;border:0;cursor:pointer;padding:0">Remove</button>
                                @elseif (! $mine && $m->user_id)
                                    <button type="button" wire:click="mountAction('flag', { message: {{ $m->id }} })" style="color:#71717a;background:none;border:0;cursor:pointer;padding:0">Report</button>
                                @endif
                            </div>
                        @endif
                    </div>
                @empty
                    <div style="{{ $sub }};margin:auto;text-align:center">No messages yet. Say hello.</div>
                @endforelse
            </div>
            <form wire:submit="send" style="border-top:1px solid rgba(113,113,122,.15);padding:12px 14px;display:flex;flex-direction:column;gap:8px">
                <textarea wire:model="body" rows="2" maxlength="4000" placeholder="Write a message…"
                          x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.send() }"
                          style="width:100%;border:1px solid rgba(113,113,122,.35);border-radius:12px;padding:9px 12px;font-size:14px;background:transparent;resize:vertical"></textarea>
                @error('body')<div style="color:#dc2626;font-size:12.5px">{{ $message }}</div>@enderror
                @error('attachment')<div style="color:#dc2626;font-size:12.5px">{{ $message }}</div>@enderror
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
                    <label style="{{ $sub }};display:flex;gap:6px;align-items:center;cursor:pointer">
                        📎 <input type="file" wire:model="attachment" accept=".pdf,.jpg,.jpeg,.png,.heic,.doc,.docx,.xls,.xlsx,.csv,.txt" style="font-size:12px;max-width:220px">
                        <span wire:loading wire:target="attachment">Uploading…</span>
                    </label>
                    <x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled" wire:target="send,attachment">Send</x-filament::button>
                </div>
                <div style="{{ $sub }}">Enter sends, Shift+Enter for a new line. Files up to 10 MB.</div>
            </form>
        @else
            <div style="margin:auto;text-align:center;padding:40px;max-width:420px">
                <div style="font-size:34px">💬</div>
                <div style="font-size:15px;font-weight:700;margin-top:6px">Choose a chat</div>
                <div style="{{ $sub }};margin-top:4px">Pick a conversation on the left, or start one with "New message".</div>
                <div style="{{ $sub }};margin-top:14px;line-height:1.5">🔒 {{ $policy }}</div>
            </div>
        @endif
    </div>
</div>
<style>@media (max-width: 900px) { .pa-chat { grid-template-columns: 1fr !important; } }</style>
</x-filament-panels::page>
