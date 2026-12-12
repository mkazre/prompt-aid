<x-filament-panels::page>
@php
    $money = fn ($v) => 'R '.number_format((float) $v, 2, '.', ' ');
    $th = 'text-align:left;font-size:12px;font-weight:600;color:#71717a;padding:8px 10px;border-bottom:1px solid rgba(113,113,122,.2);white-space:nowrap';
    $td = 'padding:9px 10px;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px;vertical-align:top';
    $sub = 'font-size:12px;color:#71717a';
    $b = $r['budget'];
    $input = 'border:1px solid rgba(113,113,122,.35);border-radius:10px;padding:7px 10px;font-size:13px;background:transparent';
@endphp
<div style="display:flex;flex-direction:column;gap:18px">
    <label style="font-size:12px;color:#71717a">Month<br><input type="month" wire:model.live="month" style="{{ $input }}"></label>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px">
        <x-pa.kpi label="Budget" :value="$b['budget'] > 0 ? $money($b['budget']) : 'Not set'" tone="blue" icon="heroicon-o-banknotes"
                  :note="$b['budget'] > 0 ? 'Shared by all officers' : 'Set it under Budget & retention'" />
        <x-pa.kpi label="Approved or paid" :value="$money($b['used'])" tone="teal" icon="heroicon-o-check-badge" note="Counts against the budget" />
        <x-pa.kpi label="Waiting for approval" :value="$money($b['pending'])" tone="amber" icon="heroicon-o-clock" note="Submitted claims" />
        <x-pa.kpi label="Left" :value="$b['left'] === null ? '—' : $money($b['left'])" :tone="$b['left'] !== null && $b['left'] < 0 ? 'red' : 'violet'" icon="heroicon-o-scale"
                  :note="$b['pct'] === null ? 'No budget set' : $b['pct'].'% used (incl. waiting)'" />
        <x-pa.kpi label="Verified visits" :value="(string) $r['visits']" tone="blue" icon="heroicon-o-map-pin" :note="$r['days'].' shift day(s)'" />
    </div>

    <div class="pa-chart-card">
        <div class="pa-chart-head"><div><div class="pa-chart-title">Per officer</div><div class="pa-chart-sub">{{ $m->format('F Y') }}</div></div></div>
        <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Officer</th><th style="{{ $th }};text-align:right">Claimed</th><th style="{{ $th }};text-align:right">Waiting</th>
                <th style="{{ $th }};text-align:right">Linked to visits</th><th style="{{ $th }};text-align:right">Not linked</th>
                <th style="{{ $th }};text-align:right">Km claimed</th><th style="{{ $th }};text-align:right">GPS km</th><th style="{{ $th }};text-align:right">Visits</th><th style="{{ $th }};text-align:right">Days</th></tr></thead>
            <tbody>
            @forelse ($r['people'] as $p)
                <tr><td style="{{ $td }};font-weight:600">{{ $p['name'] }}</td>
                    <td style="{{ $td }};text-align:right">{{ $money($p['claimed']) }}</td>
                    <td style="{{ $td }};text-align:right">{{ $p['pending'] > 0 ? $money($p['pending']) : '—' }}</td>
                    <td style="{{ $td }};text-align:right">{{ $p['linked'] }} of {{ $p['lines'] }}</td>
                    <td style="{{ $td }};text-align:right;{{ $p['unlinked'] > 0 ? 'color:#b45309;font-weight:600' : '' }}">{{ $p['unlinked'] > 0 ? $money($p['unlinked']) : '—' }}</td>
                    <td style="{{ $td }};text-align:right">{{ $p['km'] > 0 ? number_format($p['km'], 1) : '—' }}</td>
                    <td style="{{ $td }};text-align:right">{{ $p['gps_km'] > 0 ? number_format($p['gps_km'], 1) : '—' }}</td>
                    <td style="{{ $td }};text-align:right">{{ $p['visits'] }}</td>
                    <td style="{{ $td }};text-align:right">{{ $p['days'] }}</td></tr>
            @empty
                <tr><td colspan="9" style="{{ $td }};color:#71717a">No transport claims this month.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        <div style="{{ $sub }};margin-top:8px">GPS km is the straight-line distance between each day's check-ins, a floor for road distance.</div>
    </div>

    <div class="pa-chart-card">
        <div class="pa-chart-head"><div><div class="pa-chart-title">Needs a question</div><div class="pa-chart-sub">Lines without a verified visit, off-site visits, days with no shift, and mileage well above the GPS trail</div></div></div>
        @forelse ($r['flags'] as $f)
            @php $l = $f['line']; @endphp
            <div style="display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px">
                <div><b>{{ $l->claim->employee?->name }}</b> · {{ $l->date->format('j M') }} · {{ $l->description }}
                    <div style="color:#b45309;font-size:12px;font-weight:600">⚠ {{ $f['why'] }}</div></div>
                <div style="white-space:nowrap;text-align:right">{{ $money($l->amount) }}<div style="{{ $sub }}">{{ $l->claim->reference }} · {{ \App\Models\Hr\ExpenseClaim::STATUSES[$l->claim->status] ?? $l->claim->status }}</div></div>
            </div>
        @empty
            <div style="{{ $sub }}">Nothing to question: every transport line is backed by an on-site visit.</div>
        @endforelse
    </div>
</div>
</x-filament-panels::page>
