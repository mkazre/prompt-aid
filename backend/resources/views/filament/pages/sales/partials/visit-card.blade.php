{{-- One visit on "My day". Params: $v (Visit), $kind (today|missed|done|upcoming), $maps, $where (closures from the page). --}}
@php
    $dir = $maps($v);
    $place = $where($v);
    $canCheckIn = in_array($kind, ['today', 'missed'], true) && ! $onSite;
    $hasTarget = (bool) $v->target();
    $canSave = ! $hasTarget && (($v->kind ?? 'customer') === 'customer' ? (bool) $v->customer : (($v->kind === 'outreach') || (bool) $v->lead));
    $kindLabel = $field && ($v->kind ?? 'customer') !== 'customer' ? (\App\Models\Sales\Visit::KINDS[$v->kind] ?? null) : null;
@endphp
<div class="pa-vcard {{ $kind === 'missed' ? 'is-missed' : ($kind === 'done' ? 'is-done' : '') }}" wire:key="visit-{{ $v->id }}">
    <div class="pa-vcard-top">
        <div class="pa-vtime">
            @php $shown = $kind === 'done' ? ($v->checked_in_at ?? $v->planned_at) : $v->planned_at; @endphp
            {{ $shown->format('H:i') }}
            <small>{{ $kind === 'done' ? 'Arrived'.($v->planned_at->isToday() ? '' : ' · planned '.$v->planned_at->format('D j M')) : ($kind === 'today' ? 'Today' : $v->planned_at->format('D j M')) }}</small>
        </div>
        @if ($kind === 'missed')
            <span class="pa-vtag bad">Missed</span>
        @elseif ($kind === 'done')
            <span class="pa-vtag ok">{{ \App\Models\Sales\Visit::OUTCOMES[$v->outcome] ?? 'Done' }}</span>
        @elseif (! $hasTarget)
            <span class="pa-vtag warn">No saved location</span>
        @endif
    </div>
    <div>
        <div class="pa-vname">{{ $v->placeName() }}</div>
        <div class="pa-vmeta">
            @if ($kindLabel)<b>{{ $kindLabel }}</b> · @endif{{ $v->purpose }}@if ($v->opportunity) · {{ $v->opportunity->label() }}@endif@if ($v->campaign) · {{ $v->campaign->name }}@endif
            @if ($place)<br>{{ $place }}@endif
            @if ($kind === 'done')
                <br>On site {{ $v->checked_in_at?->format('H:i') }}–{{ $v->checked_out_at?->format('H:i') }}@if ($v->off_site) · off site ({{ number_format((int) $v->check_in_distance) }} m)@endif
            @endif
        </div>
    </div>

    @if ($canCheckIn && $canSave)
        <label class="pa-vsave"><input type="checkbox" x-model="save[{{ $v->id }}]"> Save this as their location (tick only when you are there)</label>
    @endif

    @if ($kind === 'done' && $transport)
        <div class="pa-vbtns">
            @if (in_array($v->id, $claimed, true))
                <span class="pa-vtag ok">Transport claimed</span>
            @else
                <button type="button" class="pa-vbtn ghost" wire:click="mountAction('claimTransport', { visit: {{ $v->id }} })">Claim transport</button>
            @endif
        </div>
    @endif

    @if ($canCheckIn || $dir)
        <div class="pa-vbtns">
            @if ($canCheckIn)
                <button type="button" class="pa-vbtn navy" @click="checkIn({{ $v->id }})" :disabled="busy === {{ $v->id }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 4.99-5.54 10.19-7.4 11.8a1 1 0 0 1-1.2 0C9.54 20.19 4 14.99 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/></svg>
                    <span x-show="busy !== {{ $v->id }}">Check in</span><span x-show="busy === {{ $v->id }}">Getting location…</span>
                </button>
            @endif
            @if ($dir && $kind !== 'done')
                <a class="pa-vbtn ghost" href="{{ $dir }}" target="_blank" rel="noopener">Directions</a>
            @endif
        </div>
    @endif
</div>
