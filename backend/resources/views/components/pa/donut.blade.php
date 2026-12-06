{{-- Donut ring with a headline in the middle and a labelled list beside it (identity never by colour alone).
     <x-pa.donut :segments="[['label' => 'Won', 'value' => 10, 'tone' => 'blue'], …]" center="62%" caption="win rate" money /> --}}
@props(['segments' => [], 'center' => null, 'caption' => null, 'money' => false, 'size' => 168, 'thickness' => 18, 'list' => true])
@php
    $segs = array_values(array_filter($segments, fn ($s) => (float) $s['value'] > 0));
    $total = array_sum(array_map(fn ($s) => (float) $s['value'], $segs));
    $r = 50 - $thickness / 2 - 1; $C = 2 * M_PI * $r;
    $gap = count($segs) > 1 ? 1.6 : 0; // small surface gap between segments
    $full = fn ($v) => $money ? 'R '.number_format((float) $v, 0, '.', ' ') : number_format((float) $v, 0, '.', ' ');
    $id = \App\Support\Charts\Chart::id('donut');
    $off = 0;
@endphp
<div {{ $attributes->class('pa-chart pa-donut-wrap')->style('position:relative') }}>
    <div class="pa-donut" style="width:{{ $size }}px;height:{{ $size }}px">
        <svg viewBox="0 0 100 100" role="img" aria-label="{{ $caption ?? 'Share' }}">
            <defs>
                @foreach ($segs as $i => $s) @php $c = \App\Support\Charts\Chart::tone($s['tone'] ?? $i); @endphp
                    <linearGradient id="{{ $id }}-{{ $i }}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="{{ $c[1] }}"/><stop offset="1" stop-color="{{ $c[0] }}"/></linearGradient>
                @endforeach
            </defs>
            <circle cx="50" cy="50" r="{{ $r }}" fill="none" stroke="#eef0f3" stroke-width="{{ $thickness }}" />
            @if ($total > 0)
                @foreach ($segs as $i => $s)
                    @php $len = (float) $s['value'] / $total * $C; $dash = max(0.01, $len - $gap); @endphp
                    <circle cx="50" cy="50" r="{{ $r }}" fill="none" stroke="url(#{{ $id }}-{{ $i }})" stroke-width="{{ $thickness }}"
                            stroke-dasharray="{{ round($dash, 3) }} {{ round($C - $dash, 3) }}" stroke-dashoffset="{{ round(-$off, 3) }}"
                            transform="rotate(-90 50 50)" @if (count($segs) === 1 || ($s['round'] ?? false)) stroke-linecap="round" @endif class="pa-hit" style="fill:none"
                            data-tip="<b>{{ $s['label'] }}</b><br>{{ $full($s['value']) }} · {{ round((float) $s['value'] / $total * 100) }}%" />
                    @php $off += $len; @endphp
                @endforeach
            @endif
        </svg>
        @php $centerText = (string) ($center ?? $full($total)); @endphp
        <div class="pa-donut-c" style="padding:0 {{ $thickness + 6 }}px"><b style="font-size:{{ mb_strlen($centerText) > 6 ? ($size < 160 ? '1.05rem' : '1.2rem') : '1.55rem' }}">{{ $centerText }}</b>@if ($caption)<span>{{ $caption }}</span>@endif</div>
    </div>
    @if ($list)
        <div class="pa-donut-list">
            @forelse ($segments as $i => $s) @php $c = \App\Support\Charts\Chart::tone($s['tone'] ?? $i); @endphp
                <div><span><i style="background:linear-gradient(135deg,{{ $c[1] }},{{ $c[0] }})"></i>{{ $s['label'] }}</span>
                    <b>{{ $full($s['value']) }}@if ($total > 0) <span style="color:#8a8f98;font-weight:500">· {{ round((float) $s['value'] / $total * 100) }}%</span>@endif</b></div>
            @empty
                <div style="color:#8a8f98">Nothing to show yet.</div>
            @endforelse
        </div>
    @endif
    {{ $slot }}
    <div class="pa-tip" aria-hidden="true"></div>
</div>
