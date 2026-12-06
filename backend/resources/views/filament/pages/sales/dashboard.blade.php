<x-filament-panels::page>
@php
    $money = fn ($v) => \App\Services\Crm\Crm::money($v);
    $big = fn ($v) => 'R '.number_format((float) $v, 0, '.', ' ');
    $opp = \App\Filament\Resources\Sales\Opportunities\OpportunityResource::class;
    $list = fn ($tab = null, $filters = []) => $opp::getUrl('index', array_filter(['tab' => $tab, 'filters' => $filters ?: null]));
    $mo = collect($d['monthly']);
    $cur = $mo->last(); $prev = $mo->slice(-2, 1)->first() ?? ['won' => 0, 'created' => 0, 'won_count' => 0, 'created_count' => 0, 'lost_count' => 0];
    $last6 = $mo->slice(-6)->values();
    $f = $d['forecast'];
    $closedNow = $cur['won_count'] + $cur['lost_count'];
    $row = 'display:flex;justify-content:space-between;gap:10px;padding:9px 0;border-bottom:1px solid #f0f0f3;font-size:13px';
    $sub = 'font-size:12.5px;color:#71717a';
@endphp
<div style="display:flex;flex-direction:column;gap:18px">
    {{-- KPI tiles with sparklines --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(196px,1fr));gap:14px">
        <x-pa.kpi label="Open pipeline" :value="$big($d['pipeline'])" tone="blue" icon="heroicon-o-funnel" :href="$list('open')"
                  :spark="$last6->pluck('created')->all()" :delta="\App\Support\Charts\Chart::delta($cur['created'], $prev['created'])" delta-label="than last month"
                  :note="$d['open_count'].' open · weighted '.\App\Support\Charts\Chart::compactMoney($d['weighted'])" />
        <x-pa.kpi label="Won this month" :value="$big($d['won_month'])" tone="red" icon="heroicon-o-trophy" :href="$list('won')"
                  :spark="$last6->pluck('won')->all()" :delta="\App\Support\Charts\Chart::delta($cur['won'], $prev['won'])"
                  :note="$d['won_month_count'].' deal(s) won'" />
        <x-pa.kpi label="Target this month" :value="$d['target'] > 0 ? $d['target_pct'].'%' : '—'" tone="teal" icon="heroicon-o-flag"
                  :href="\App\Filament\Pages\Sales\ForecastPage::getUrl()"
                  :note="$d['target'] > 0 ? $big($d['won_month']).' of '.$big($d['target']) : 'No target set yet'" />
        <x-pa.kpi label="Field visits this week" :value="(string) $d['visits_week']" tone="violet" icon="heroicon-o-map-pin"
                  :href="\App\Filament\Pages\Sales\MyDayPage::getUrl()"
                  :note="$d['visits_today'].' planned today'.($d['visits_off_site'] ? ' · '.$d['visits_off_site'].' off site' : '')" />
        <x-pa.kpi label="Closing this month" :value="$big($d['closing_amount'])" tone="amber" icon="heroicon-o-calendar-days" :href="$list('month')"
                  :note="$d['closing_count'].' deal(s)'.($d['overdue'] ? ' · '.$d['overdue'].' past the close date' : '')" />
        <x-pa.kpi label="Average deal · 90 days" :value="$d['avg_deal'] === null ? '—' : $big($d['avg_deal'])" tone="blue" icon="heroicon-o-banknotes"
                  :spark="$last6->map(fn ($m) => $m['won_count'] ? $m['won'] / $m['won_count'] : 0)->all()"
                  :note="$d['cycle_days'] === null ? 'No deals won yet' : 'About '.$d['cycle_days'].' day(s) to close'" />
        @if ($d['manager'])
            <x-pa.kpi label="Discounts to approve" :value="(string) $d['approvals']" tone="red" icon="heroicon-o-scale"
                      :href="\App\Filament\Resources\Sales\Approvals\ApprovalResource::getUrl('index')" note="Waiting for you" />
        @else
            <x-pa.kpi label="My discount requests" :value="(string) $d['my_waiting']" tone="amber" icon="heroicon-o-scale" note="Waiting for a manager" />
        @endif
    </div>

    {{-- Twin bars + win-rate ring --}}
    <div style="display:grid;grid-template-columns:minmax(0,2fr) minmax(300px,1fr);gap:16px" class="pa-dash-row">
        <div class="pa-chart-card">
            <div class="pa-chart-head">
                <div><div class="pa-chart-title">New pipeline vs won</div><div class="pa-chart-sub">Value of deals created and deals won, last 12 months</div></div>
            </div>
            <x-pa.bars money :labels="$mo->pluck('label')->all()" :titles="$mo->pluck('full')->all()"
                       :series="[['name' => 'New pipeline', 'values' => $mo->pluck('created')->all(), 'tone' => 'blue'], ['name' => 'Won', 'values' => $mo->pluck('won')->all(), 'tone' => 'amber']]" />
        </div>
        <div class="pa-chart-card">
            <div class="pa-chart-head"><div><div class="pa-chart-title">Win rate</div><div class="pa-chart-sub">Deals closed in the last 90 days</div></div></div>
            <x-pa.donut :center="$d['win_rate'] === null ? '—' : $d['win_rate'].'%'" caption="won"
                        :segments="[['label' => 'Won', 'value' => $mo->slice(-3)->sum('won_count'), 'tone' => 'blue'], ['label' => 'Lost', 'value' => $mo->slice(-3)->sum('lost_count'), 'tone' => 'slate']]" />
            <div style="{{ $sub }};margin-top:.75rem">This month: {{ $cur['won_count'] }} won, {{ $cur['lost_count'] }} lost{{ $closedNow ? ' ('.round($cur['won_count'] / $closedNow * 100).'% won)' : '' }}.</div>
        </div>
    </div>

    {{-- Area trend + forecast donut + stage donut --}}
    <div style="display:grid;grid-template-columns:minmax(0,2fr) minmax(300px,1fr);gap:16px" class="pa-dash-row">
        <div class="pa-chart-card">
            <div class="pa-chart-head">
                <div><div class="pa-chart-title">Revenue won</div><div class="pa-chart-sub">Monthly value of won deals · best month highlighted</div></div>
                <div class="pa-legend"><span><i style="background:#d0211c"></i>Won</span></div>
            </div>
            <x-pa.area money name="Won" tone="red" :labels="$mo->pluck('label')->all()" :titles="$mo->pluck('full')->all()" :values="$mo->pluck('won')->all()" />
        </div>
        <div class="pa-chart-card">
            <div class="pa-chart-head"><div><div class="pa-chart-title">This month's forecast</div><div class="pa-chart-sub">Won so far plus open deals closing this month</div></div></div>
            <x-pa.donut money :center="\App\Support\Charts\Chart::compactMoney($f['won'] + $f['commit'] + $f['best_case'] + $f['pipeline'])" caption="this month"
                        :segments="[['label' => 'Won', 'value' => $f['won'], 'tone' => 'blue'], ['label' => 'Commit', 'value' => $f['commit'], 'tone' => 'amber'], ['label' => 'Best case', 'value' => $f['best_case'], 'tone' => 'red'], ['label' => 'Pipeline', 'value' => $f['pipeline'], 'tone' => 'slate']]" />
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px">
        <div class="pa-chart-card">
            <div class="pa-chart-head"><div><div class="pa-chart-title">Open pipeline by stage</div><div class="pa-chart-sub">Value of open deals in each stage</div></div></div>
            <x-pa.donut money :center="\App\Support\Charts\Chart::compactMoney($d['pipeline'])" caption="{{ $d['open_count'] }} open deal(s)" :size="150" :thickness="16"
                        :segments="collect($d['stages'])->values()->map(fn ($st, $i) => ['label' => $st['name'].' · '.$st['count'], 'value' => $st['amount'], 'tone' => $i])->all()" />
        </div>
        <div class="pa-chart-card">
            <div class="pa-chart-head"><div><div class="pa-chart-title">Closing this month (and overdue)</div></div>
                <a href="{{ $list('month') }}" style="font-size:12.5px;font-weight:600;color:#2563eb">View all</a></div>
            @forelse ($d['closing'] as $o)
                <div style="{{ $row }}">
                    <span style="min-width:0"><a href="{{ $opp::getUrl('edit', ['record' => $o->id]) }}" style="font-weight:700;color:#0f1115">{{ $o->name }}</a>
                        <span style="color:#71717a"> · {{ $o->customer?->name }} · {{ $o->stage?->name }}@if ($d['manager']) · {{ $o->owner?->name }}@endif</span></span>
                    <span style="white-space:nowrap;font-variant-numeric:tabular-nums"><span style="{{ $o->isOverdue() ? 'color:#dc2626;font-weight:700' : 'color:#71717a' }}">{{ $o->close_date?->format('j M') }}</span> · <b>{{ $money($o->amount) }}</b></span>
                </div>
            @empty
                <div style="{{ $sub }}">Nothing closing this month.</div>
            @endforelse
        </div>
        @if ($d['manager'])
            <div class="pa-chart-card">
                <div class="pa-chart-head"><div><div class="pa-chart-title">Top sellers this month</div></div></div>
                @php $topAmt = max(1, collect($d['leaders'])->max('amount')); @endphp
                @forelse ($d['leaders'] as $i => $l)
                    <div style="padding:7px 0">
                        <div style="display:flex;justify-content:space-between;font-size:13px"><span><b>{{ $i + 1 }}.</b> {{ $l['name'] }} <span style="color:#71717a">· {{ $l['count'] }} won</span></span><b style="font-variant-numeric:tabular-nums">{{ $money($l['amount']) }}</b></div>
                        <div style="height:6px;background:#f0f1f4;border-radius:999px;margin-top:5px;overflow:hidden"><div style="height:100%;width:{{ max(3, round($l['amount'] / $topAmt * 100)) }}%;background:var(--pa-grad-blue);border-radius:999px"></div></div>
                    </div>
                @empty
                    <div style="{{ $sub }}">No deals won this month yet.</div>
                @endforelse
            </div>
        @endif
    </div>
</div>
<style>@media (max-width: 1100px) { .pa-dash-row { grid-template-columns: minmax(0, 1fr) !important; } }</style>
</x-filament-panels::page>
