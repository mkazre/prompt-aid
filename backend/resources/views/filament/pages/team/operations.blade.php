<x-filament-panels::page>
@php
    $t = $d['today']; $o = $d['onboarding']; $k = $d['tasks'];
    $th = 'text-align:left;font-size:12px;font-weight:600;color:#71717a;padding:8px 10px;border-bottom:1px solid rgba(113,113,122,.2);white-space:nowrap';
    $td = 'padding:9px 10px;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px;vertical-align:top';
    $sub = 'font-size:12px;color:#71717a';
    $band = ['success' => '#047857', 'warning' => '#b45309', 'danger' => '#b91c1c', 'gray' => '#64748b'];
    $bar = ['success' => 'linear-gradient(90deg,#0d9488,#5eead4)', 'warning' => 'linear-gradient(90deg,#f59e0b,#fcd34d)', 'danger' => 'linear-gradient(90deg,#d0211c,#fb7185)', 'gray' => '#cbd5e1'];
    $money = fn ($v) => 'R '.number_format((float) $v, 2, '.', ' ');
    $row = fn ($label, $value) => '<div style="display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px"><span style="color:#71717a">'.e($label).'</span><b>'.e($value).'</b></div>';
    [$teamLabel] = \App\Services\Team\Scorecard::band($d['team_score']);
@endphp
<div style="display:flex;flex-direction:column;gap:18px">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px">
        <x-pa.kpi label="On duty now" :value="(string) $t['on_duty']" tone="blue" icon="heroicon-o-finger-print" :note="$t['checked_in'].' checked in today'"
                  :href="$canTrack ? \App\Filament\Pages\Crm\AttendancePage::getUrl() : null" />
        <x-pa.kpi label="Visits today" :value="$t['visits_done'].' / '.$t['visits_planned']" tone="teal" icon="heroicon-o-map-pin"
                  :note="($t['visits_on_site_now'] ? $t['visits_on_site_now'].' on site now · ' : '').$t['off_site'].' off site'" />
        <x-pa.kpi label="Daily reports" :value="$t['reports_in'].' / '.$t['checked_in']" tone="violet" icon="heroicon-o-document-text"
                  :note="'Due by '.$t['reports_due']" :href="\App\Filament\Pages\Team\DailyReportsPage::getUrl()" />
        <x-pa.kpi label="Open escalations" :value="(string) $k['escalations_open']" :tone="$k['escalations_open'] ? 'red' : 'slate'" icon="heroicon-o-exclamation-triangle"
                  :note="$k['overdue_now'].' task(s) overdue'" />
        <x-pa.kpi label="Onboarding queue" :value="(string) ($o['intake'] + $o['verification'])" tone="amber" icon="heroicon-o-shield-check"
                  :note="$o['intake'].' at intake · '.$o['verification'].' at verification'" :href="\App\Filament\Resources\ProviderApplications\ProviderApplicationResource::getUrl()" />
        <x-pa.kpi label="Team KPI score" :value="$d['team_score'] === null ? '—' : (string) $d['team_score']" tone="blue" icon="heroicon-o-chart-bar-square"
                  :note="$teamLabel.' · '.now()->format('F')" :href="\App\Filament\Pages\Team\ScorecardsPage::getUrl()" />
    </div>

    <div class="pa-chart-card">
        <div class="pa-chart-head"><div><div class="pa-chart-title">Partnership pipelines</div><div class="pa-chart-sub">Open leads per department; new, converted and lost in {{ now()->format('F') }}</div></div></div>
        <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Department</th><th style="{{ $th }};text-align:right">Open leads</th><th style="{{ $th }};text-align:right">New</th>
                <th style="{{ $th }};text-align:right">Converted</th><th style="{{ $th }};text-align:right">Lost</th><th style="{{ $th }};text-align:right">Open tasks</th>
                <th style="{{ $th }};text-align:right">Overdue</th><th style="{{ $th }};text-align:right">Escalations</th></tr></thead>
            <tbody>
            @foreach ($d['pipelines'] as $p)
                <tr><td style="{{ $td }};font-weight:600">{{ $p['name'] }}</td>
                    <td style="{{ $td }};text-align:right">{{ $p['open'] }}</td><td style="{{ $td }};text-align:right">{{ $p['new'] }}</td>
                    <td style="{{ $td }};text-align:right">{{ $p['converted'] }}</td><td style="{{ $td }};text-align:right">{{ $p['lost'] }}</td>
                    <td style="{{ $td }};text-align:right">{{ $p['tasks_open'] }}</td>
                    <td style="{{ $td }};text-align:right;{{ $p['tasks_overdue'] ? 'color:#b45309;font-weight:600' : '' }}">{{ $p['tasks_overdue'] }}</td>
                    <td style="{{ $td }};text-align:right;{{ $p['escalations'] ? 'color:#b91c1c;font-weight:600' : '' }}">{{ $p['escalations'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px">
        <div class="pa-chart-card">
            <div class="pa-chart-head"><div><div class="pa-chart-title">Provider onboarding</div><div class="pa-chart-sub">Two-stage gate · {{ now()->format('F') }}</div></div></div>
            {!! $row('Waiting at stage 1 (intake)', $o['intake']) !!}
            {!! $row('Waiting at stage 2 (verification)', $o['verification']) !!}
            {!! $row('Oldest waiting', $o['oldest_days'] === null ? '—' : $o['oldest_days'].' day(s)') !!}
            {!! $row('Intakes completed', $o['intakes']) !!}
            {!! $row('Approved and live', $o['approved']) !!}
            {!! $row('Rejected', $o['rejected']) !!}
        </div>
        <div class="pa-chart-card">
            <div class="pa-chart-head"><div><div class="pa-chart-title">Tasks</div><div class="pa-chart-sub">{{ now()->format('F') }} so far</div></div></div>
            {!! $row('Created', $k['created']) !!}
            {!! $row('Completed', $k['completed']) !!}
            {!! $row('Completed on time', $k['on_time_pct'] === null ? '—' : $k['on_time_pct'].'%') !!}
            {!! $row('Overdue now', $k['overdue_now']) !!}
            {!! $row('Escalated this month', $k['escalated']) !!}
            {!! $row('Escalations resolved', $k['escalations_resolved']) !!}
        </div>
        @if ($canTrack && $d['transport'])
            @php $b = $d['transport']; @endphp
            <div class="pa-chart-card">
                <div class="pa-chart-head"><div><div class="pa-chart-title">Transport budget</div><div class="pa-chart-sub">{{ now()->format('F') }}</div></div></div>
                {!! $row('Budget', $b['budget'] > 0 ? $money($b['budget']) : 'Not set') !!}
                {!! $row('Approved or paid', $money($b['used'])) !!}
                {!! $row('Waiting for approval', $money($b['pending'])) !!}
                {!! $row('Left', $b['left'] === null ? '—' : $money($b['left'])) !!}
                <div style="margin-top:8px"><a href="{{ \App\Filament\Pages\Crm\TransportPage::getUrl() }}" style="font-size:13px;color:#2563eb;font-weight:600">Transport reconciliation →</a></div>
            </div>
        @endif
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px">
        <div class="pa-chart-card">
            <div class="pa-chart-head"><div><div class="pa-chart-title">KPI scores</div><div class="pa-chart-sub">{{ now()->format('F') }} to date · out of 100</div></div></div>
            @forelse ($d['team'] as $c)
                @php [$bl, $bt] = $c['band']; @endphp
                <div style="display:grid;grid-template-columns:minmax(110px,160px) 1fr 92px;gap:10px;align-items:center;padding:6px 0;font-size:13px">
                    <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $c['user']->name }}</span>
                    <div style="height:8px;border-radius:4px;background:rgba(113,113,122,.14);overflow:hidden"><div style="height:100%;width:{{ $c['score'] ?? 0 }}%;border-radius:4px;background:{{ $bar[$bt] }}"></div></div>
                    <span style="text-align:right"><b>{{ $c['score'] ?? '—' }}</b> <span style="font-size:11.5px;color:{{ $band[$bt] }}">{{ $bl }}</span></span>
                </div>
            @empty
                <div style="{{ $sub }}">No officers with activity yet this month.</div>
            @endforelse
        </div>
        @if ($canTrack)
            <div class="pa-chart-card">
                <div class="pa-chart-head"><div><div class="pa-chart-title">Checked in today</div><div class="pa-chart-sub">Shift check-ins (this view is logged)</div></div></div>
                @forelse ($t['officers'] as $s)
                    <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px">
                        <span>{{ $s['name'] }}</span>
                        <span style="{{ $s['status'] === 'on_duty' ? 'color:#047857;font-weight:600' : 'color:#71717a' }}">{{ \App\Models\Field\Shift::STATUSES[$s['status']] ?? $s['status'] }} · since {{ $s['since'] }}</span>
                    </div>
                @empty
                    <div style="{{ $sub }}">Nobody has checked in yet today.</div>
                @endforelse
            </div>
        @endif
        @if ($canOversee && $d['flags_open'])
            <div class="pa-chart-card" style="border-left:4px solid #d0211c">
                <div class="pa-chart-title">{{ $d['flags_open'] }} reported chat message(s)</div>
                <a href="{{ \App\Filament\Pages\Team\ChatOversightPage::getUrl() }}" style="font-size:13px;color:#2563eb;font-weight:600">Open chat oversight →</a>
            </div>
        @endif
    </div>
</div>
</x-filament-panels::page>
