<x-filament-panels::page>
@php
    $sub = 'font-size:12px;color:#71717a';
    $input = 'border:1px solid rgba(113,113,122,.35);border-radius:10px;padding:7px 10px;font-size:13px;background:transparent';
    $band = ['success' => '#047857', 'warning' => '#b45309', 'danger' => '#b91c1c', 'gray' => '#64748b'];
    $bar = ['success' => 'linear-gradient(90deg,#0d9488,#5eead4)', 'warning' => 'linear-gradient(90deg,#f59e0b,#fcd34d)', 'danger' => 'linear-gradient(90deg,#d0211c,#fb7185)', 'gray' => '#cbd5e1'];
    $fmt = fn ($v, $unit) => $v === null ? '—' : ($unit === '%' ? $v.'%' : rtrim(rtrim(number_format((float) $v, 1, '.', ' '), '0'), '.'));
    $money = fn ($v) => 'R '.number_format((float) $v, 2, '.', ' ');
@endphp
<div style="display:flex;flex-direction:column;gap:18px">
    <div style="display:flex;gap:14px;align-items:end;flex-wrap:wrap">
        <label style="{{ $sub }}">Month<br><input type="month" wire:model.live="month" max="{{ now()->format('Y-m') }}" style="{{ $input }}"></label>
        @if ($all && $team !== null)
            @php [$bl, $bt] = \App\Services\Team\Scorecard::band($team); @endphp
            <div style="padding-bottom:4px;font-size:14px">Team average <b style="font-size:18px">{{ $team }}</b> · <span style="color:{{ $band[$bt] }};font-weight:600">{{ $bl }}</span></div>
        @endif
        @if ($m->isCurrentMonth())<div style="{{ $sub }};padding-bottom:6px">Month to date: targets are for the whole month.</div>@endif
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:16px">
    @forelse ($cards as $c)
        @php [$label, $tone] = $c['band']; $x = $c['extra']; @endphp
        <div class="pa-chart-card" wire:key="sc-{{ $c['user']->id }}">
            <div style="display:flex;justify-content:space-between;align-items:start;gap:10px">
                <div><div style="font-size:15px;font-weight:700">{{ $c['user']->name }}</div>
                    <div style="font-size:12.5px;font-weight:600;color:{{ $band[$tone] }}">{{ $label }}</div></div>
                <div style="text-align:right"><div style="font-size:30px;font-weight:800;line-height:1">{{ $c['score'] ?? '—' }}</div><div style="{{ $sub }}">score</div></div>
            </div>
            <div style="display:flex;flex-direction:column;gap:10px;margin-top:14px">
                @foreach ($c['rows'] as $key => $r)
                    @php $p = $r['pct']; $t = $p === null ? 'gray' : ($p >= 85 ? 'success' : ($p >= 60 ? 'warning' : 'danger')); @endphp
                    <div title="{{ $r['detail'] ?? '' }}">
                        <div style="display:flex;justify-content:space-between;gap:8px;font-size:12.5px">
                            <span>{{ $r['label'] }}</span>
                            <span><b>{{ $fmt($r['actual'], $r['unit']) }}</b> <span style="color:#71717a">/ {{ $fmt($r['target'], $r['unit']) }}</span></span>
                        </div>
                        <div style="height:8px;border-radius:4px;background:rgba(113,113,122,.14);margin-top:4px;overflow:hidden">
                            <div style="height:100%;width:{{ $p ?? 0 }}%;border-radius:4px;background:{{ $bar[$t] }}"></div>
                        </div>
                        @if ($r['detail'])<div style="{{ $sub }};margin-top:2px">{{ $r['detail'] }}</div>@endif
                    </div>
                @endforeach
            </div>
            <div style="{{ $sub }};margin-top:12px;line-height:1.6;border-top:1px solid rgba(113,113,122,.12);padding-top:8px">
                {{ \App\Models\Field\Shift::hours($x['hours']) }} on duty · {{ $x['off_site'] }} off-site visit(s) · {{ $x['escalations'] }} escalation(s)<br>
                Transport {{ $money($x['transport']) }}@if ($x['cost_per_visit'] !== null) · {{ $money($x['cost_per_visit']) }} per verified visit @endif
            </div>
            @if ($canTarget)
                <div style="text-align:right;margin-top:8px"><x-filament::button size="xs" color="gray" wire:click="mountAction('targets', { user: {{ $c['user']->id }} })">Targets</x-filament::button></div>
            @endif
        </div>
    @empty
        <div class="pa-chart-card" style="{{ $sub }}">No officers with activity this month. Officers appear once they are in a department, check in, visit or report.</div>
    @endforelse
    </div>
</div>
</x-filament-panels::page>
