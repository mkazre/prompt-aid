<x-filament-panels::page>
@php
    $th = 'text-align:left;font-size:12px;font-weight:600;color:#71717a;padding:8px 10px;border-bottom:1px solid rgba(113,113,122,.2);white-space:nowrap';
    $td = 'padding:9px 10px;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px;vertical-align:top';
    $sub = 'font-size:12px;color:#71717a';
    $map = fn ($lat, $lng) => $lat !== null ? '<a href="https://www.google.com/maps/search/?api=1&query='.$lat.','.$lng.'" target="_blank" rel="noopener" style="color:#257de0;font-size:12px">map</a>' : '';
    $hours = fn ($m) => \App\Models\Field\Shift::hours($m);
    $input = 'border:1px solid rgba(113,113,122,.35);border-radius:10px;padding:7px 10px;font-size:13px;background:transparent';
@endphp
<div style="display:flex;flex-direction:column;gap:18px">
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:end">
        <label style="font-size:12px;color:#71717a">From<br><input type="date" wire:model.live="from" style="{{ $input }}"></label>
        <label style="font-size:12px;color:#71717a">To<br><input type="date" wire:model.live="to" style="{{ $input }}"></label>
        <label style="font-size:12px;color:#71717a">Officer<br>
            <select wire:model.live="officer" style="{{ $input }};min-width:200px">
                <option value="">Everyone</option>
                @foreach ($officers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </label>
    </div>

    <div class="pa-chart-card">
        <div class="pa-chart-head"><div><div class="pa-chart-title">Summary</div><div class="pa-chart-sub">Per officer for the period</div></div></div>
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Officer</th><th style="{{ $th }};text-align:right">Days</th><th style="{{ $th }};text-align:right">Hours</th>
                <th style="{{ $th }};text-align:right">Visits</th><th style="{{ $th }};text-align:right">Off site</th><th style="{{ $th }};text-align:right">Not checked out</th></tr></thead>
            <tbody>
            @forelse ($summary as $s)
                <tr><td style="{{ $td }};font-weight:600">{{ $s['name'] }}</td><td style="{{ $td }};text-align:right">{{ $s['days'] }}</td>
                    <td style="{{ $td }};text-align:right">{{ $hours($s['minutes']) }}</td><td style="{{ $td }};text-align:right">{{ $s['visits'] }}</td>
                    <td style="{{ $td }};text-align:right;{{ $s['off_site'] ? 'color:#b45309;font-weight:600' : '' }}">{{ $s['off_site'] }}</td>
                    <td style="{{ $td }};text-align:right;{{ $s['not_closed'] ? 'color:#b91c1c;font-weight:600' : '' }}">{{ $s['not_closed'] }}</td></tr>
            @empty
                <tr><td colspan="6" style="{{ $td }};color:#71717a">No shifts in this period.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="pa-chart-card">
        <div class="pa-chart-head"><div><div class="pa-chart-title">Register</div><div class="pa-chart-sub">Every shift, newest first. "map" opens the reading taken at that moment.</div></div></div>
        <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Date</th><th style="{{ $th }}">Officer</th><th style="{{ $th }}">Start</th><th style="{{ $th }}">End</th>
                <th style="{{ $th }};text-align:right">Hours</th><th style="{{ $th }};text-align:right">Visits</th><th style="{{ $th }};text-align:right">GPS km</th><th style="{{ $th }}">Status</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                @php $s = $r['shift']; @endphp
                <tr>
                    <td style="{{ $td }};white-space:nowrap">{{ $s->work_date->format('D j M') }}</td>
                    <td style="{{ $td }}">{{ $s->user?->name }}@if ($s->plan)<div style="{{ $sub }}">{{ \Illuminate\Support\Str::limit($s->plan, 80) }}</div>@endif</td>
                    <td style="{{ $td }};white-space:nowrap">{{ $s->started_at->format('H:i') }} {!! $map($s->start_lat, $s->start_lng) !!}
                        @if ($s->start_accuracy)<div style="{{ $sub }}">±{{ number_format($s->start_accuracy) }} m</div>@endif</td>
                    <td style="{{ $td }};white-space:nowrap">{{ $s->ended_at?->format('H:i') ?? '—' }} {!! $map($s->end_lat, $s->end_lng) !!}
                        @if ($s->end_note)<div style="{{ $sub }};white-space:pre-line">{{ \Illuminate\Support\Str::limit($s->end_note, 120) }}</div>@endif</td>
                    <td style="{{ $td }};text-align:right">{{ $hours($r['minutes']) }}</td>
                    <td style="{{ $td }};text-align:right">{{ $r['visits'] }}@if ($r['off_site'])<div style="{{ $sub }};color:#b45309">{{ $r['off_site'] }} off site</div>@endif</td>
                    <td style="{{ $td }};text-align:right">{{ $r['km'] !== null ? number_format($r['km'], 1) : '—' }}</td>
                    <td style="{{ $td }}"><span style="font-size:12px;font-weight:700;padding:2px 8px;border-radius:999px;background:{{ ['on_duty' => '#e0ecff', 'ended' => '#e3f6ee', 'not_closed' => '#fdeeed'][$s->status] ?? '#eee' }}">{{ \App\Models\Field\Shift::STATUSES[$s->status] ?? $s->status }}</span>
                        @if ($s->location_purged_at)<div style="{{ $sub }}">Location removed (retention)</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="8" style="{{ $td }};color:#71717a">No shifts in this period.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        <div style="{{ $sub }};margin-top:8px">GPS km is the straight-line distance between the day's check-ins: a floor for the distance travelled, not road kilometres.</div>
    </div>

    <div class="pa-chart-card">
        <div class="pa-chart-head"><div><div class="pa-chart-title">Location notice</div><div class="pa-chart-sub">Who has accepted the current notice (version {{ $version }})</div></div></div>
        <table style="width:100%;border-collapse:collapse">
            <tbody>
            @foreach ($consents as $c)
                <tr><td style="{{ $td }}">{{ $c['name'] }}</td>
                    <td style="{{ $td }}">
                        @if ($c['consent'] && $c['consent']->notice_version === $version)
                            <span style="color:#047857;font-weight:600">Accepted {{ $c['consent']->consented_at->format('j M Y H:i') }}</span>
                        @elseif ($c['consent'])
                            <span style="color:#b45309">Accepted an older version ({{ $c['consent']->notice_version }})</span>
                        @else
                            <span style="color:#71717a">Not yet</span>
                        @endif
                    </td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
</x-filament-panels::page>
