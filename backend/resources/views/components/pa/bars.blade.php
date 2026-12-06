{{-- Grouped (twin) gradient bars with a hover tooltip.
     <x-pa.bars :labels="['Jan', …]" :titles="['January 2026', …]" :series="[['name' => 'Won', 'values' => [...], 'tone' => 'blue'], …]" money /> --}}
@props(['labels' => [], 'titles' => [], 'series' => [], 'money' => false, 'height' => 250])
@php
    $W = 680; $H = (int) $height; $pl = 54; $pr = 8; $pt = 14; $pb = 30;
    $n = max(1, count($labels)); $k = max(1, count($series));
    $max = 0;
    foreach ($series as $s) { $max = max($max, ...array_map('floatval', $s['values'] ?: [0])); }
    [$top, $step] = \App\Support\Charts\Chart::scale($max);
    $pw = $W - $pl - $pr; $ph = $H - $pt - $pb;
    $gw = $pw / $n;
    $bw = min(16, ($gw * 0.62 - ($k - 1) * 4) / $k);
    $groupW = $k * $bw + ($k - 1) * 4;
    $y = fn ($v) => $pt + $ph - ($top > 0 ? $v / $top * $ph : 0);
    $fmt = fn ($v) => $money ? \App\Support\Charts\Chart::compactMoney($v) : \App\Support\Charts\Chart::compact($v);
    $full = fn ($v) => $money ? 'R '.number_format((float) $v, 0, '.', ' ') : number_format((float) $v, 0, '.', ' ');
    $id = \App\Support\Charts\Chart::id('bars');
    // A bar with rounded top corners (4px) sitting on the baseline.
    $bar = function ($x, $v) use ($y, $bw, $pt, $ph) {
        $y0 = $pt + $ph; $y1 = $y($v); $h = $y0 - $y1;
        if ($h <= 0) return '';
        $r = min(4, $bw / 2, $h);
        return sprintf('M%.1f %.1f V%.1f Q%.1f %.1f %.1f %.1f H%.1f Q%.1f %.1f %.1f %.1f V%.1f Z',
            $x, $y0, $y1 + $r, $x, $y1, $x + $r, $y1, $x + $bw - $r, $x + $bw, $y1, $x + $bw, $y1 + $r, $y0);
    };
@endphp
<div {{ $attributes->class('pa-chart')->style('position:relative') }}>
    @if (count($series) > 1)
        <div class="pa-legend" style="margin-bottom:.5rem">
            @foreach ($series as $i => $s) @php $c = \App\Support\Charts\Chart::tone($s['tone'] ?? $i); @endphp
                <span><i style="background:linear-gradient(180deg,{{ $c[0] }},{{ $c[1] }})"></i>{{ $s['name'] }}</span>
            @endforeach
        </div>
    @endif
    <svg viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="{{ collect($series)->pluck('name')->join(' and ') }} by period">
        <defs>
            @foreach ($series as $i => $s) @php $c = \App\Support\Charts\Chart::tone($s['tone'] ?? $i); @endphp
                <linearGradient id="{{ $id }}-{{ $i }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{{ $c[0] }}"/><stop offset="1" stop-color="{{ $c[1] }}" stop-opacity=".75"/></linearGradient>
            @endforeach
        </defs>
        <g class="pa-grid pa-axis">
            @for ($v = 0; $v <= $top + 0.0001; $v += $step)
                <line x1="{{ $pl }}" x2="{{ $W - $pr }}" y1="{{ round($y($v), 1) }}" y2="{{ round($y($v), 1) }}" @if ($v == 0) style="stroke:#d9dce2" @endif />
                <text x="{{ $pl - 8 }}" y="{{ round($y($v), 1) + 4 }}" text-anchor="end">{{ $fmt($v) }}</text>
            @endfor
        </g>
        @foreach ($labels as $j => $label)
            @php
                $gx = $pl + $gw * $j; $x0 = $gx + ($gw - $groupW) / 2;
                $tip = '<b>'.e($titles[$j] ?? $label).'</b>';
                foreach ($series as $i => $s) { $c = \App\Support\Charts\Chart::tone($s['tone'] ?? $i); $tip .= '<br><i class="k" style="background:'.$c[0].'"></i>'.e($s['name']).': <b>'.e($full($s['values'][$j] ?? 0)).'</b>'; }
            @endphp
            <g class="pa-col">
                <rect class="pa-hover-bg" x="{{ round($gx + 2, 1) }}" y="{{ $pt }}" width="{{ round($gw - 4, 1) }}" height="{{ $ph }}" rx="8" />
                @foreach ($series as $i => $s)
                    <path d="{{ $bar($x0 + $i * ($bw + 4), (float) ($s['values'][$j] ?? 0)) }}" fill="url(#{{ $id }}-{{ $i }})" />
                @endforeach
                <text class="pa-axis" x="{{ round($gx + $gw / 2, 1) }}" y="{{ $H - 9 }}" text-anchor="middle" style="fill:#8a8f98;font-size:11px">{{ $label }}</text>
                <rect class="pa-hit" x="{{ round($gx, 1) }}" y="{{ $pt }}" width="{{ round($gw, 1) }}" height="{{ $ph }}" data-tip="{{ $tip }}" data-tip-y="{{ round($y(max(array_map(fn ($s) => (float) ($s['values'][$j] ?? 0), $series ?: [['values' => [0]]]))), 1) }}" />
            </g>
        @endforeach
    </svg>
    <div class="pa-tip" aria-hidden="true"></div>
</div>
