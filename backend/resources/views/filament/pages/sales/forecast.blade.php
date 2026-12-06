{{-- Staff → Sales → Forecast (App\Filament\Pages\Sales\ForecastPage). $f from ForecastService::build(). --}}
@php
    $big = fn ($v) => 'R '.number_format((float) $v, 0, '.', ' ');
    $t = $f['total'];
    $segs = [['won', 'Won', '#12805C', '#22C38E'], ['commit', 'Commit', '#2563EB', '#0EA5E9'], ['best_case', 'Best case', '#7C3AED', '#A78BFA'], ['pipeline', 'Pipeline', '#94A3B8', '#CBD5E1']];
    $bar = function (array $r) use ($segs, $big) {
        $total = $r['won'] + $r['commit'] + $r['best_case'] + $r['pipeline'];
        $scale = max($total, $r['target'], 1);
        $html = '<div class="pa-fc-bar" role="img" aria-label="'.e('Won '.$big($r['won']).', commit '.$big($r['commit']).', best case '.$big($r['best_case']).', pipeline '.$big($r['pipeline']).($r['target'] > 0 ? ', target '.$big($r['target']) : '')).'">';
        foreach ($segs as [$k, $label, $a, $b]) {
            if ($r[$k] > 0) {
                $html .= '<span style="width:'.round($r[$k] / $scale * 100, 2).'%;background:linear-gradient(90deg,'.$a.','.$b.')" title="'.e($label.': '.$big($r[$k])).'"></span>';
            }
        }
        if ($r['target'] > 0) {
            $html .= '<i style="left:'.round($r['target'] / $scale * 100, 2).'%" title="'.e('Target '.$big($r['target'])).'"></i>';
        }

        return $html.'</div>';
    };
    $pctTone = fn ($p) => $p === null ? '' : ($p >= 100 ? 'ok' : ($p >= 60 ? 'mid' : 'low'));
@endphp
<x-filament-panels::page>
<style>
    .pa-fc{display:flex;flex-direction:column;gap:18px}
    .pa-fc-ctl{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between}
    .pa-fc-ctl .grp{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
    .pa-fc-pill{display:inline-flex;padding:4px;border-radius:999px;background:#fff;box-shadow:0 0 0 1px #e2e8f0}
    .pa-fc-pill button{border:0;background:transparent;border-radius:999px;padding:7px 16px;font-weight:700;font-size:13px;color:#475569;cursor:pointer}
    .pa-fc-pill button.on{background:linear-gradient(135deg,#0A1F4D,#2563EB);color:#fff}
    .pa-fc-nav{display:flex;align-items:center;gap:6px;font-weight:800;color:#0A1F4D;font-size:15px}
    .pa-fc-nav button{width:34px;height:34px;border-radius:999px;border:0;background:#fff;box-shadow:0 0 0 1px #e2e8f0;cursor:pointer;font-size:16px;color:#0A1F4D}
    .pa-fc-ctl select{border-radius:999px;border:0;box-shadow:0 0 0 1px #e2e8f0;padding:7px 34px 7px 14px;font-size:13px;font-weight:600;background-color:#fff}
    .pa-fc-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px}
    .pa-fc-card{background:#fff;border-radius:20px;padding:18px 20px;box-shadow:0 0 0 1px #e6eaf2,0 10px 24px -20px rgba(10,31,77,.35)}
    .pa-fc-card h2{margin:0;font-size:15px;font-weight:800;color:#0f172a}
    .pa-fc-card .sub{font-size:12.5px;color:#64748b;margin-top:2px}
    .pa-fc-bar{position:relative;display:flex;height:14px;border-radius:999px;background:#eef1f6;overflow:visible;gap:2px}
    .pa-fc-bar span{height:100%;border-radius:999px;min-width:4px}
    .pa-fc-bar i{position:absolute;top:-5px;bottom:-5px;width:3px;margin-left:-1.5px;border-radius:3px;background:#0A1F4D;box-shadow:0 0 0 2px #fff}
    .pa-fc-big .pa-fc-bar{height:22px}
    .pa-fc-legend{display:flex;flex-wrap:wrap;gap:14px;margin-top:12px;font-size:12.5px;color:#475569}
    .pa-fc-legend span{display:inline-flex;align-items:center;gap:6px}
    .pa-fc-legend b{font-variant-numeric:tabular-nums;color:#0f172a}
    .pa-fc-legend em{width:10px;height:10px;border-radius:3px;display:inline-block}
    .pa-fc-table{width:100%;border-collapse:separate;border-spacing:0;font-size:13.5px}
    .pa-fc-table th{font-size:11px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#64748b;text-align:left;padding:10px 10px;border-bottom:1px solid #eef1f6;white-space:nowrap}
    .pa-fc-table td{padding:12px 10px;border-bottom:1px solid #f1f4f9;vertical-align:middle}
    .pa-fc-table .num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
    .pa-fc-table tfoot td{font-weight:800;border-bottom:0;background:#f8fafc}
    .pa-fc-name{font-weight:800;color:#0f172a}
    .pa-fc-pct{display:inline-block;min-width:46px;text-align:center;font-weight:800;font-size:12px;padding:3px 8px;border-radius:999px;background:#eef1f6;color:#475569}
    .pa-fc-pct.ok{background:#e3f6ee;color:#047857}.pa-fc-pct.mid{background:#e8efff;color:#1d4ed8}.pa-fc-pct.low{background:#fff4e0;color:#b45309}
    .pa-fc-note{font-size:12px;color:#64748b;max-width:260px}
    .pa-fc-adj{border:0;background:transparent;color:#2563EB;font-weight:700;font-size:12.5px;cursor:pointer;padding:0}
    .pa-fc-scroll{overflow-x:auto}
    .dark .pa-fc-card{background:#0f172a;box-shadow:0 0 0 1px #1e293b}.dark .pa-fc-card h2,.dark .pa-fc-name{color:#f1f5f9}
</style>

<div class="pa-fc">
    <div class="pa-fc-ctl">
        <div class="grp">
            <div class="pa-fc-pill" role="group" aria-label="Period">
                <button type="button" class="{{ $range === 'month' ? 'on' : '' }}" wire:click="$set('range', 'month')">Month</button>
                <button type="button" class="{{ $range === 'quarter' ? 'on' : '' }}" wire:click="$set('range', 'quarter')">Quarter</button>
            </div>
            <div class="pa-fc-nav">
                <button type="button" wire:click="shift(-1)" aria-label="Previous">‹</button>
                <span>{{ $f['label'] }}</span>
                <button type="button" wire:click="shift(1)" aria-label="Next">›</button>
            </div>
        </div>
        @if ($territories)
            <select wire:model.live="territory" aria-label="Territory">
                <option value="">All territories</option>
                @foreach ($territories as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        @endif
    </div>

    <div class="pa-fc-kpis">
        <x-pa.kpi label="Target" :value="$t['target'] > 0 ? $big($t['target']) : '—'" tone="slate" icon="heroicon-o-flag"
                  :note="$t['target'] > 0 ? 'Still to win: '.$big($t['gap']) : 'No target set'" :href="\App\Filament\Resources\Sales\Targets\TargetResource::getUrl()" />
        <x-pa.kpi label="Won" :value="$big($t['won'])" tone="teal" icon="heroicon-o-trophy"
                  :note="$t['won_count'].' deal(s)'.($t['attainment'] !== null ? ' · '.$t['attainment'].'% of target' : '')" />
        <x-pa.kpi label="Won + commit" :value="$big($t['projected'])" tone="blue" icon="heroicon-o-check-badge"
                  :note="$t['target'] > 0 ? ($t['projected'] >= $t['target'] ? 'On track to reach the target' : 'Short by '.$big($t['target'] - $t['projected'])) : 'What we expect to close'" />
        <x-pa.kpi label="Open in the period" :value="$big($t['commit'] + $t['best_case'] + $t['pipeline'])" tone="violet" icon="heroicon-o-funnel"
                  :note="$t['coverage'] !== null ? 'Covers what is left '.$t['coverage'].'×' : 'Deals closing in the period'" />
        @if ($f['manager'])
            <x-pa.kpi label="Team call" :value="$t['manager'] !== null ? $big($t['manager']) : ($t['call'] !== null ? $big($t['call']) : '—')" tone="amber" icon="heroicon-o-megaphone"
                      :note="$t['manager'] !== null ? 'With manager adjustments' : ($t['call'] !== null ? 'Reps\' own calls' : 'No calls yet')" />
        @endif
    </div>

    <div class="pa-fc-card pa-fc-big">
        <h2>{{ $f['manager'] ? 'Team forecast' : 'My forecast' }} · {{ $f['label'] }}</h2>
        <div class="sub" style="margin-bottom:14px">Won so far, then open deals closing in the period by forecast category. The dark line is the target.</div>
        {!! $bar($t) !!}
        <div class="pa-fc-legend">
            @foreach ($segs as [$k, $label, $a, $b])
                <span><em style="background:linear-gradient(135deg,{{ $a }},{{ $b }})"></em>{{ $label }} <b>{{ $big($t[$k]) }}</b></span>
            @endforeach
            @if ($t['target'] > 0)<span><em style="background:#0A1F4D;width:3px"></em>Target <b>{{ $big($t['target']) }}</b></span>@endif
        </div>
    </div>

    <div class="pa-fc-card">
        <h2>{{ $f['manager'] ? 'By rep' : 'My numbers' }}</h2>
        <div class="sub" style="margin-bottom:8px">Calls are for {{ $callMonth }}. Visits = field visits finished in the period.</div>
        @if (! $f['rows'])
            <div class="sub" style="padding:18px 0">Nobody on the sales team{{ $territories && $this->territory ? ' in this territory' : '' }} yet.</div>
        @else
        <div class="pa-fc-scroll">
            <table class="pa-fc-table">
                <thead><tr>
                    <th>Rep</th><th style="min-width:220px">Forecast</th><th class="num">Target</th><th class="num">Won</th><th class="num">%</th>
                    <th class="num">Commit</th><th class="num">Best case</th><th class="num">Pipeline</th><th class="num">Visits</th><th class="num">Call</th>
                    @if ($f['manager'])<th class="num">Manager</th><th></th>@endif
                </tr></thead>
                <tbody>
                @foreach ($f['rows'] as $r)
                    <tr wire:key="fc-{{ $r['id'] }}">
                        <td><div class="pa-fc-name">{{ $r['name'] }}</div>@if ($r['call_note'])<div class="pa-fc-note">“{{ $r['call_note'] }}”</div>@endif</td>
                        <td>{!! $bar($r) !!}</td>
                        <td class="num">{{ $r['target'] > 0 ? $big($r['target']) : '—' }}</td>
                        <td class="num"><b>{{ $big($r['won']) }}</b></td>
                        <td class="num"><span class="pa-fc-pct {{ $pctTone($r['attainment']) }}">{{ $r['attainment'] === null ? '—' : $r['attainment'].'%' }}</span></td>
                        <td class="num">{{ $big($r['commit']) }}</td>
                        <td class="num">{{ $big($r['best_case']) }}</td>
                        <td class="num">{{ $big($r['pipeline']) }}</td>
                        <td class="num">{{ $r['visits'] }}{{ $r['target_visits'] ? ' / '.$r['target_visits'] : '' }}</td>
                        <td class="num">{{ $r['call'] === null ? '—' : $big($r['call']) }}</td>
                        @if ($f['manager'])
                            <td class="num">{{ $r['manager'] === null ? '—' : $big($r['manager']) }}@if ($r['manager_note'])<div class="pa-fc-note" style="margin-left:auto">{{ $r['manager_note'] }}</div>@endif</td>
                            <td class="num">
                                @if ($r['id'] !== auth()->id() || \App\Services\Sales\Sales::can('setup'))
                                    <button type="button" class="pa-fc-adj" wire:click="mountAction('adjust', {{ json_encode(['user' => $r['id']]) }})">Adjust</button>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
                @if ($f['manager'] && count($f['rows']) > 1)
                    <tfoot><tr>
                        <td>Team</td><td></td>
                        <td class="num">{{ $t['target'] > 0 ? $big($t['target']) : '—' }}</td>
                        <td class="num">{{ $big($t['won']) }}</td>
                        <td class="num"><span class="pa-fc-pct {{ $pctTone($t['attainment']) }}">{{ $t['attainment'] === null ? '—' : $t['attainment'].'%' }}</span></td>
                        <td class="num">{{ $big($t['commit']) }}</td><td class="num">{{ $big($t['best_case']) }}</td><td class="num">{{ $big($t['pipeline']) }}</td>
                        <td class="num">{{ $t['visits'] }}</td>
                        <td class="num">{{ $t['call'] === null ? '—' : $big($t['call']) }}</td>
                        <td class="num">{{ $t['manager'] === null ? '—' : $big($t['manager']) }}</td><td></td>
                    </tr></tfoot>
                @endif
            </table>
        </div>
        @endif
    </div>
</div>
</x-filament-panels::page>
