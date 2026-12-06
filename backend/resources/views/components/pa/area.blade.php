{{-- Smooth area line with a gradient fill, a crosshair tooltip and a highlighted point (the best period by default).
     <x-pa.area :labels="[...]" :titles="[...]" :values="[...]" name="Won" tone="red" money /> --}}
@props(['labels' => [], 'titles' => [], 'values' => [], 'name' => 'Value', 'tone' => 'blue', 'money' => false, 'height' => 250, 'highlight' => null])
@php
    $W = 680; $H = (int) $height; $pl = 54; $pr = 14; $pt = 18; $pb = 30;
    $vals = array_map('floatval', array_values($values));
    $n = count($vals);
    [$top, $step] = \App\Support\Charts\Chart::scale($n ? max($vals) : 0);
    $pw = $W - $pl - $pr; $ph = $H - $pt - $pb;
    $x = fn ($i) => $pl + ($n > 1 ? $pw * $i / ($n - 1) : $pw / 2);
    $y = fn ($v) => $pt + $ph - ($top > 0 ? $v / $top * $ph : 0);
    $pts = []; foreach ($vals as $i => $v) { $pts[] = [$x($i), $y($v)]; }
    $base = $pt + $ph;
    $line = \App\Support\Charts\Chart::smooth($pts, $base);
    $areaD = $n ? $line.sprintf(' L%.1f %.1f L%.1f %.1f Z', $pts[$n - 1][0], $base, $pts[0][0], $base) : '';
    $hi = $highlight ?? ($n ? array_search(max($vals), $vals, true) : null);
    $c = \App\Support\Charts\Chart::tone($tone);
    $fmt = fn ($v) => $money ? \App\Support\Charts\Chart::compactMoney($v) : \App\Support\Charts\Chart::compact($v);
    $full = fn ($v) => $money ? 'R '.number_format((float) $v, 0, '.', ' ') : number_format((float) $v, 0, '.', ' ');
    $id = \App\Support\Charts\Chart::id('area');
    $slot = $n > 1 ? $pw / ($n - 1) : $pw;
@endphp
<div {{ $attributes->class('pa-chart')->style('position:relative') }}>
    <svg viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="{{ $name }} trend">
        <defs>
            <linearGradient id="{{ $id }}-f" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{{ $c[0] }}" stop-opacity=".28"/><stop offset="1" stop-color="{{ $c[0] }}" stop-opacity="0"/></linearGradient>
            <linearGradient id="{{ $id }}-s" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="{{ $c[1] }}"/><stop offset="1" stop-color="{{ $c[0] }}"/></linearGradient>
        </defs>
        <g class="pa-grid pa-axis">
            @for ($v = 0; $v <= $top + 0.0001; $v += $step)
                <line x1="{{ $pl }}" x2="{{ $W - $pr }}" y1="{{ round($y($v), 1) }}" y2="{{ round($y($v), 1) }}" @if ($v == 0) style="stroke:#d9dce2" @endif />
                <text x="{{ $pl - 8 }}" y="{{ round($y($v), 1) + 4 }}" text-anchor="end">{{ $fmt($v) }}</text>
            @endfor
            @foreach ($labels as $i => $l)
                <text x="{{ round($x($i), 1) }}" y="{{ $H - 9 }}" text-anchor="middle">{{ $l }}</text>
            @endforeach
        </g>
        @if ($n)
            <path d="{{ $areaD }}" fill="url(#{{ $id }}-f)" />
            <path d="{{ $line }}" fill="none" stroke="url(#{{ $id }}-s)" stroke-width="2.5" stroke-linecap="round" />
            @if ($hi !== null && $hi !== false)
                <line x1="{{ round($pts[$hi][0], 1) }}" x2="{{ round($pts[$hi][0], 1) }}" y1="{{ round($pts[$hi][1], 1) }}" y2="{{ $base }}" stroke="{{ $c[0] }}" stroke-dasharray="3 4" stroke-opacity=".5" />
                <circle cx="{{ round($pts[$hi][0], 1) }}" cy="{{ round($pts[$hi][1], 1) }}" r="11" fill="{{ $c[0] }}" fill-opacity=".14" />
                <circle class="pa-dot" cx="{{ round($pts[$hi][0], 1) }}" cy="{{ round($pts[$hi][1], 1) }}" r="5.5" fill="{{ $c[0] }}" />
                <g transform="translate({{ round(min(max($pts[$hi][0], $pl + 40), $W - $pr - 40), 1) }} {{ round(max($pts[$hi][1] - 22, 12), 1) }})">
                    <rect x="-38" y="-14" width="76" height="22" rx="6" fill="#0f1115" />
                    <text x="0" y="1.5" text-anchor="middle" fill="#fff" style="font-size:11.5px;font-weight:700">{{ $fmt($vals[$hi]) }}</text>
                </g>
            @endif
            @foreach ($pts as $i => $p)
                <g class="pa-col">
                    <rect class="pa-hit" x="{{ round($p[0] - $slot / 2, 1) }}" y="{{ $pt }}" width="{{ round($slot, 1) }}" height="{{ $ph }}"
                          data-tip="<b>{{ e($titles[$i] ?? ($labels[$i] ?? '')) }}</b><br><i class=&quot;k&quot; style=&quot;background:{{ $c[0] }}&quot;></i>{{ e($name) }}: <b>{{ e($full($vals[$i])) }}</b>"
                          data-tip-y="{{ round($p[1], 1) }}" data-tip-x="{{ round($p[0], 1) }}" data-dot="{{ $c[0] }}" />
                </g>
            @endforeach
        @endif
    </svg>
    <div class="pa-tip" aria-hidden="true"></div>
</div>
