<x-filament-panels::page>
@php $sub = 'font-size:12px;color:#71717a'; @endphp
<div style="display:flex;flex-direction:column;gap:14px;max-width:900px">
    @forelse ($items as $a)
        @php $r = $reads[$a->id] ?? null; $new = ! $r; $important = $a->priority === 'important'; $st = $stats[$a->id] ?? null; @endphp
        <div class="pa-chart-card" wire:key="ann-{{ $a->id }}" style="{{ $important ? 'border-left:4px solid #d0211c' : 'border-left:4px solid #f59e0b' }}">
            <div style="display:flex;justify-content:space-between;gap:12px;align-items:start;flex-wrap:wrap">
                <div>
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                        @if ($important)<span style="padding:2px 9px;border-radius:999px;font-size:11.5px;font-weight:700;background:rgba(208,33,28,.12);color:#d0211c">Important</span>@endif
                        @if ($new)<span style="padding:2px 9px;border-radius:999px;font-size:11.5px;font-weight:700;background:rgba(37,99,235,.12);color:#2563eb">New</span>@endif
                        <span style="font-size:16px;font-weight:700">{{ $a->title }}</span>
                    </div>
                    <div style="{{ $sub }};margin-top:3px">{{ $a->author?->name ?? 'Management' }} · {{ $a->published_at->format('j M Y H:i') }} · {{ $a->department ? 'For '.$a->department->name : 'For everyone' }}
                        @if ($a->expires_at) · until {{ $a->expires_at->format('j M H:i') }}@endif</div>
                </div>
                @if ($publisher)
                    <x-filament::button size="xs" color="gray" wire:click="mountAction('withdraw', { announcement: {{ $a->id }} })">Withdraw</x-filament::button>
                @endif
            </div>
            <div class="fi-prose" style="font-size:14px;line-height:1.6;margin-top:10px">{!! \App\Services\Crm\Crm::markdown($a->body) !!}</div>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:12px;flex-wrap:wrap">
                @if ($a->requires_ack && $a->published_by !== $me->id)
                    @if ($r?->acknowledged_at)
                        <span style="font-size:13px;color:#047857;font-weight:600">✓ You confirmed on {{ $r->acknowledged_at->format('j M H:i') }}</span>
                    @else
                        <x-filament::button size="sm" icon="heroicon-o-check" wire:click="acknowledge({{ $a->id }})">I have read and understood</x-filament::button>
                    @endif
                @else
                    <span></span>
                @endif
                @if ($st)
                    <span style="{{ $sub }}">Read by {{ $st['read'] }} of {{ $st['audience'] }}@if ($a->requires_ack) · confirmed by {{ $st['acknowledged'] }}@endif
                        @if (! empty($st['missing']) && count($st['missing']) <= 8) · waiting for {{ implode(', ', $st['missing']) }}@endif</span>
                @endif
            </div>
        </div>
    @empty
        <div class="pa-chart-card" style="{{ $sub }}">No announcements at the moment.</div>
    @endforelse
</div>
</x-filament-panels::page>
