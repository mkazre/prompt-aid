{{-- Super admin main dashboard, top part (App\Filament\Dashboard\Widgets\BusinessOverviewWidget). Data: PlatformOverview. --}}
@php
    $Ch = \App\Support\Charts\Chart::class;
    $big = fn ($v) => 'R '.number_format((float) $v, 0, '.', ' ');
    $n = fn ($v) => number_format((int) $v, 0, '.', ' ');
    $ok = is_array($d);
    if ($ok) {
        $rev = $d['revenue']; $cur = end($rev);
        $mix = collect($d['by_service'])->map(fn ($s) => end($s['values']))->all();
        $tones = ['consults' => 'blue', 'pharmacy' => 'red', 'shuttle' => 'amber', 'subscriptions' => 'teal'];
        $statusTones = ['completed' => 'teal', 'confirmed' => 'blue', 'checked_in' => 'violet', 'pending' => 'amber', 'cancelled' => 'red', 'no_show' => 'slate', 'matching' => 'slate'];
        $statusLabels = ['completed' => 'Completed', 'confirmed' => 'Confirmed', 'checked_in' => 'Checked in', 'pending' => 'Pending', 'cancelled' => 'Cancelled', 'no_show' => 'No-show', 'matching' => 'Matching'];
        $apptMonth = array_sum($d['appointment_status']);
    }
@endphp
<x-filament-widgets::widget>
<div class="pa-ov">
    {{-- Greeting band --}}
    <section class="pa-ov-hero">
        <span class="pa-ov-blob b1"></span><span class="pa-ov-blob b2"></span><span class="pa-ov-dots"></span>
        <div class="pa-ov-hero-copy">
            <div class="pa-ov-eyebrow"><i></i>{{ now()->format('l, j F Y') }}</div>
            <h1>{{ $greeting }}, {{ $firstName }}</h1>
            <p>Here is how Prompt Aid is doing this month. Live requests are further down.</p>
        </div>
        @if ($ok)
            <div class="pa-ov-hero-figs">
                <div><b>{{ $big($cur) }}</b><span>collected this month</span></div>
                <div><b>{{ $n(end($d['appointments'])) }}</b><span>appointments booked</span></div>
                <div><b>{{ $n($d['counts']['patients']) }}</b><span>patients on Prompt Aid</span></div>
            </div>
        @endif
    </section>

    {{-- Shortcut cards --}}
    @if ($shortcuts)
        <div class="pa-ov-head"><h2>Jump to</h2><span>The main parts of the panel</span></div>
        <div class="pa-ov-shortcuts">
            @foreach ($shortcuts as $i => $s)
                <a class="pa-ov-sc" href="{{ $s['url'] }}" style="--g:{{ $s['grad'] }};--d:{{ $i * 0.03 }}s">
                    <span class="pa-ov-sc-ic" aria-hidden="true">{!! $s['svg'] !!}</span>
                    <span class="pa-ov-sc-body">
                        <span class="pa-ov-sc-label">{{ $s['label'] }}</span>
                        <span class="pa-ov-sc-cap">@if ($s['count'] !== null)<b>{{ $n($s['count']) }}</b> @endif{{ $s['caption'] }}</span>
                    </span>
                    <span class="pa-ov-sc-go" aria-hidden="true">→</span>
                </a>
            @endforeach
        </div>
    @endif

    @if (! $ok)
        <div class="pa-chart-card" style="padding:18px">The overview could not be loaded just now. The live figures below are unaffected.</div>
    @else
        {{-- KPI tiles --}}
        <div class="pa-ov-head"><h2>This month</h2><span>Compared with last month · sparkline = last 12 months</span></div>
        <div class="pa-ov-kpis">
            <x-pa.kpi label="Revenue collected" :value="$big($cur)" tone="red" icon="pa-wallet" :spark="$rev" :delta="$d['deltas']['revenue']" note="Consults, pharmacy, shuttle and subscriptions" />
            <x-pa.kpi label="Appointments booked" :value="$n(end($d['appointments']))" tone="blue" icon="pa-calendar-check" :spark="$d['appointments']" :delta="$d['deltas']['appointments']" />
            <x-pa.kpi label="Shuttle rides" :value="$n(end($d['rides']))" tone="amber" icon="pa-van" :spark="$d['rides']" :delta="$d['deltas']['rides']" />
            <x-pa.kpi label="New patients" :value="$n(end($d['patients']))" tone="teal" icon="pa-user-round-plus" :spark="$d['patients']" :delta="$d['deltas']['patients']" />
        </div>

        {{-- Revenue trend + mix --}}
        <div class="pa-ov-row">
            <div class="pa-chart-card">
                <div class="pa-chart-head">
                    <div><div class="pa-chart-title">Revenue collected</div><div class="pa-chart-sub">Last 12 months · best month highlighted</div></div>
                    <div class="pa-legend"><span><i style="background:#d0211c"></i>Revenue</span></div>
                </div>
                @if (array_sum($rev) > 0)
                    <x-pa.area money name="Revenue" tone="red" :labels="$d['labels']" :titles="$d['titles']" :values="$rev" />
                @else
                    <div class="pa-ov-empty">No payments collected in the last 12 months yet. The chart fills in as patients pay for consults, medicine and rides.</div>
                @endif
            </div>
            <div class="pa-chart-card">
                <div class="pa-chart-head"><div><div class="pa-chart-title">Where it came from</div><div class="pa-chart-sub">Revenue this month by service</div></div></div>
                <x-pa.donut money :center="$Ch::compactMoney($cur)" caption="this month"
                    :segments="collect($d['by_service'])->map(fn ($s, $k) => ['label' => $s['label'], 'value' => end($s['values']), 'tone' => $tones[$k] ?? 'slate'])->values()->all()" />
                @if ($cur <= 0)<div class="pa-chart-sub" style="margin-top:.6rem">No payments collected yet this month.</div>@endif
            </div>
        </div>

        {{-- Activity + appointment status --}}
        <div class="pa-ov-row">
            <div class="pa-chart-card">
                <div class="pa-chart-head">
                    <div><div class="pa-chart-title">Activity</div><div class="pa-chart-sub">Appointments, shuttle rides and pharmacy orders created each month</div></div>
                </div>
                <x-pa.bars :labels="$d['labels']" :titles="$d['titles']"
                    :series="[['name' => 'Appointments', 'values' => $d['appointments'], 'tone' => 'blue'], ['name' => 'Rides', 'values' => $d['rides'], 'tone' => 'amber'], ['name' => 'Orders', 'values' => $d['orders'], 'tone' => 'teal']]" />
            </div>
            <div class="pa-chart-card">
                <div class="pa-chart-head"><div><div class="pa-chart-title">Appointments this month</div><div class="pa-chart-sub">By status</div></div></div>
                <x-pa.donut :center="$n($apptMonth)" caption="booked"
                    :segments="collect($d['appointment_status'])->map(fn ($v, $k) => ['label' => $statusLabels[$k] ?? ucfirst(str_replace('_', ' ', $k)), 'value' => $v, 'tone' => $statusTones[$k] ?? 'slate'])->values()->all()" />
                @if (! $apptMonth)<div class="pa-chart-sub" style="margin-top:.6rem">No appointments booked yet this month.</div>@endif
            </div>
        </div>
    @endif
</div>
</x-filament-widgets::widget>
