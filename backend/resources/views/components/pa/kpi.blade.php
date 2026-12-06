{{-- KPI tile: icon, label, big value, a sparkline and "+0.5% than last month".
     <x-pa.kpi label="Won this month" value="R 120 000" :spark="[...]" :delta="12.5" tone="blue" icon="heroicon-o-trophy" href="…" /> --}}
@props(['label', 'value', 'spark' => [], 'delta' => null, 'deltaLabel' => 'than last month', 'tone' => 'blue', 'icon' => null, 'href' => null, 'note' => null, 'invert' => false])
@php
    $c = \App\Support\Charts\Chart::tone($tone);
    $vals = array_map('floatval', array_values($spark));
    $n = count($vals); $max = $n ? max($vals) : 0; $min = $n ? min($vals) : 0; $span = max($max - $min, 1e-9);
    $pts = []; foreach ($vals as $i => $v) { $pts[] = [($n > 1 ? 96 * $i / ($n - 1) : 48), 32 - ($max == $min ? 14 : ($v - $min) / $span * 28)]; }
    $line = \App\Support\Charts\Chart::smooth($pts, 34);
    $id = \App\Support\Charts\Chart::id('spark');
    $good = $delta === null ? null : ($invert ? $delta <= 0 : $delta >= 0);
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class(['pa-kpi', $tone])->style('text-decoration:none;color:inherit;display:block') }}>
    <div class="pa-kpi-top">
        @if ($icon)<span class="pa-kpi-ic">{{ svg($icon) }}</span>@endif
        <span class="pa-kpi-label">{{ $label }}</span>
    </div>
    <div class="pa-kpi-row">
        <div class="pa-kpi-value">{{ $value }}</div>
        @if ($n > 1)
            <svg class="pa-kpi-spark" viewBox="0 0 96 36" preserveAspectRatio="none" aria-hidden="true">
                <defs><linearGradient id="{{ $id }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{{ $c[0] }}" stop-opacity=".25"/><stop offset="1" stop-color="{{ $c[0] }}" stop-opacity="0"/></linearGradient></defs>
                <path d="{{ $line }} L96 36 L0 36 Z" fill="url(#{{ $id }})" />
                <path d="{{ $line }}" fill="none" stroke="{{ $c[0] }}" stroke-width="2" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                <circle cx="{{ round(end($pts)[0], 1) }}" cy="{{ round(end($pts)[1], 1) }}" r="2.6" fill="{{ $c[0] }}" stroke="#fff" stroke-width="1.5" />
            </svg>
        @endif
    </div>
    <div class="pa-kpi-delta">
        @if ($delta !== null)
            <b class="{{ $good ? 'up' : 'down' }}">{{ $delta >= 0 ? '▲ +' : '▼ ' }}{{ rtrim(rtrim(number_format($delta, 1, '.', ''), '0'), '.') }}%</b> {{ $deltaLabel }}
        @elseif ($note)
            {{ $note }}
        @else
            &nbsp;
        @endif
    </div>
    @if ($note && $delta !== null)<div class="pa-kpi-note">{{ $note }}</div>@endif
</{{ $tag }}>
