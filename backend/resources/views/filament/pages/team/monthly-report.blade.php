<x-filament-panels::page>
@php
    $c = $r['coverage']; $o = $r['onboarding']; $k = $r['tasks']; $e = $r['expenditure']; $g = $r['governance']; $rep = $r['reports'];
    $th = 'text-align:left;font-size:12px;font-weight:600;color:#71717a;padding:7px 10px;border-bottom:1px solid rgba(113,113,122,.2);white-space:nowrap';
    $td = 'padding:7px 10px;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px;vertical-align:top';
    $sub = 'font-size:12px;color:#71717a';
    $input = 'border:1px solid rgba(113,113,122,.35);border-radius:10px;padding:7px 10px;font-size:13px;background:transparent';
    $money = fn ($v) => $v === null ? '—' : 'R '.number_format((float) $v, 2, '.', ' ');
    $row = fn ($label, $value) => '<div style="display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px"><span style="color:#71717a">'.e($label).'</span><b>'.e($value).'</b></div>';
    $band = ['success' => '#047857', 'warning' => '#b45309', 'danger' => '#b91c1c', 'gray' => '#64748b'];
    $b = $e['budget'];
    $pct = fn ($a, $t) => $t > 0 ? (int) round($a / $t * 100).'%' : '—';
@endphp
<div class="pa-monthly" style="display:flex;flex-direction:column;gap:16px">
    <div class="pa-noprint" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
        <label style="{{ $sub }}">Month<br><input type="month" wire:model.live="month" max="{{ now()->format('Y-m') }}" style="{{ $input }}"></label>
        <x-filament::button color="gray" icon="heroicon-o-printer" x-on:click="window.print()">Print / save as PDF</x-filament::button>
    </div>

    <div class="pa-chart-card">
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:end">
            <div><div style="font-size:12px;font-weight:700;letter-spacing:.06em;color:#d0211c;text-transform:uppercase">PromptAid · Officers Management System</div>
                <div style="font-size:22px;font-weight:800;margin-top:2px">Monthly operations & expenditure report</div>
                <div style="{{ $sub }}">{{ $m->format('F Y') }} · prepared {{ now()->format('j M Y H:i') }}{{ $m->isCurrentMonth() ? ' · month to date' : '' }}</div></div>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-top:14px">
            @foreach ([
                ['Officers active', $c['officers']], ['Shift days', $c['shift_days']], ['Hours on duty', \App\Models\Field\Shift::hours($c['hours'])],
                ['Verified visits', $c['verified'].' of '.$c['visits']], ['Providers approved', $o['approved']], ['Transport', $money($e['transport'])],
            ] as [$l, $v])
                <div style="padding:10px 12px;border-radius:12px;background:rgba(113,113,122,.07)"><div style="{{ $sub }}">{{ $l }}</div><div style="font-size:18px;font-weight:800">{{ $v }}</div></div>
            @endforeach
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px">
        <div class="pa-chart-card">
            <div class="pa-chart-title">1. Field coverage</div>
            {!! $row('Shift days (officer-days)', $c['shift_days']) !!}
            {!! $row('Days not checked out', $c['not_closed']) !!}
            {!! $row('Visits checked in', $c['visits']) !!}
            {!! $row('Verified on site', $c['verified']) !!}
            {!! $row('Off site', $c['off_site']) !!}
            @foreach ($c['by_kind'] as $bk)
                {!! $row('· '.$bk['label'], $bk['n']) !!}
            @endforeach
        </div>
        <div class="pa-chart-card">
            <div class="pa-chart-title">2. Provider onboarding</div>
            {!! $row('Intakes completed (stage 1)', $o['intakes']) !!}
            {!! $row('Approved and live (stage 2)', $o['approved']) !!}
            {!! $row('Rejected', $o['rejected']) !!}
            {!! $row('Waiting now at intake', $o['intake']) !!}
            {!! $row('Waiting now at verification', $o['verification']) !!}
            <div class="pa-chart-title" style="margin-top:14px">3. Tasks & escalations</div>
            {!! $row('Created', $k['created']) !!}
            {!! $row('Completed', $k['completed'].($k['on_time_pct'] !== null ? ' ('.$k['on_time_pct'].'% on time)' : '')) !!}
            {!! $row('Escalated', $k['escalated']) !!}
            {!! $row('Escalations resolved', $k['escalations_resolved']) !!}
            {!! $row('Escalations still open', $k['escalations_open']) !!}
        </div>
    </div>

    <div class="pa-chart-card">
        <div class="pa-chart-title">4. Partnership pipelines by department</div>
        <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse;margin-top:6px">
            <thead><tr><th style="{{ $th }}">Department</th><th style="{{ $th }};text-align:right">New leads</th><th style="{{ $th }};text-align:right">Converted</th>
                <th style="{{ $th }};text-align:right">Lost</th><th style="{{ $th }};text-align:right">Open at month end</th><th style="{{ $th }};text-align:right">Open escalations</th></tr></thead>
            <tbody>
            @foreach ($r['pipelines'] as $p)
                <tr><td style="{{ $td }};font-weight:600">{{ $p['name'] }}</td><td style="{{ $td }};text-align:right">{{ $p['new'] }}</td>
                    <td style="{{ $td }};text-align:right">{{ $p['converted'] }}</td><td style="{{ $td }};text-align:right">{{ $p['lost'] }}</td>
                    <td style="{{ $td }};text-align:right">{{ $p['open'] }}</td><td style="{{ $td }};text-align:right">{{ $p['escalations'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <div style="{{ $sub }};margin-top:6px">"Open" is the position when the report was prepared.</div>
    </div>

    <div class="pa-chart-card">
        <div class="pa-chart-title">5. Officer KPI scorecards</div>
        <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse;margin-top:6px">
            <thead><tr><th style="{{ $th }}">Officer</th><th style="{{ $th }};text-align:right">Score</th>
                @foreach (\App\Services\Team\Scorecard::METRICS as $mm)<th style="{{ $th }};text-align:right">{{ $mm[0] }}</th>@endforeach
                <th style="{{ $th }};text-align:right">Transport</th></tr></thead>
            <tbody>
            @forelse ($r['team'] as $sc)
                <tr><td style="{{ $td }};font-weight:600">{{ $sc['user']->name }}</td>
                    <td style="{{ $td }};text-align:right"><b>{{ $sc['score'] ?? '—' }}</b> <span style="font-size:11px;color:{{ $band[$sc['band'][1]] }}">{{ $sc['band'][0] }}</span></td>
                    @foreach ($sc['rows'] as $row2)
                        <td style="{{ $td }};text-align:right">{{ $row2['actual'] === null ? '—' : $row2['actual'].($row2['unit'] === '%' ? '%' : '') }}<span style="{{ $sub }}"> / {{ rtrim(rtrim(number_format($row2['target'], 1, '.', ''), '0'), '.') }}{{ $row2['unit'] === '%' ? '%' : '' }}</span></td>
                    @endforeach
                    <td style="{{ $td }};text-align:right">{{ $money($sc['extra']['transport']) }}</td></tr>
            @empty
                <tr><td colspan="10" style="{{ $td }};color:#71717a">No officer activity this month.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px">
        <div class="pa-chart-card">
            <div class="pa-chart-title">6. Daily reports</div>
            {!! $row('Expected (days worked)', $rep['expected']) !!}
            {!! $row('Submitted', $rep['submitted'].' ('.$pct($rep['submitted'], $rep['expected']).')') !!}
            {!! $row('Submitted late', $rep['late']) !!}
            {!! $row('Missing', $rep['missing']) !!}
            {!! $row('Returned for more detail', $rep['returned']) !!}
        </div>
        <div class="pa-chart-card">
            <div class="pa-chart-title">7. Expenditure</div>
            {!! $row('Transport budget', $b && $b['budget'] > 0 ? $money($b['budget']) : 'Not set') !!}
            {!! $row('Transport claimed (submitted, approved, paid)', $money($e['transport']).($b && $b['budget'] > 0 ? ' · '.$pct($e['transport'], $b['budget']).' of budget' : '')) !!}
            @foreach ($e['by_category'] as $cat => $v)
                {!! $row('· '.$cat, $money($v)) !!}
            @endforeach
            {!! $row('Transport per verified visit', $money($e['per_visit'])) !!}
            {!! $row('Transport lines that need a question', $e['flags']) !!}
            @foreach ($e['other'] as $cat => $v)
                {!! $row('Other approved claims · '.$cat, $money($v)) !!}
            @endforeach
        </div>
        <div class="pa-chart-card">
            <div class="pa-chart-title">8. Governance & privacy</div>
            {!! $row('Team chat reviews by management', $g['chat_reviews']) !!}
            {!! $row('Chat messages reported', $g['flags_raised']) !!}
            {!! $row('Reports handled', $g['flags_handled']) !!}
            {!! $row('Reports still open', $g['flags_open']) !!}
            {!! $row('Views of attendance / GPS / transport logs', $g['tracking_views']) !!}
            {!! $row('Officers who accepted the current location notice', $g['consents']) !!}
            <div style="{{ $sub }};margin-top:6px">Every review and view is in the audit trail.</div>
        </div>
    </div>
</div>
<style>
@media print {
    .fi-sidebar, .fi-topbar, .fi-header-actions, .pa-noprint, .fi-sidebar-close-overlay, [data-pa-mods] { display: none !important; }
    .fi-main { padding: 0 !important; max-width: none !important; }
    .fi-layout, .fi-main-ctn { margin: 0 !important; padding: 0 !important; }
    .pa-chart-card { break-inside: avoid; box-shadow: none !important; border: 1px solid #ddd !important; }
    body { background: #fff !important; }
}
</style>
</x-filament-panels::page>
