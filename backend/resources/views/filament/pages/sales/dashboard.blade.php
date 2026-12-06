<x-filament-panels::page>
@php
    $s = \App\Filament\Pages\Payroll\PayrollPage::styles();
    $BAR = '#257de0';
    $money = fn ($v) => \App\Services\Crm\Crm::money($v);
    $opp = \App\Filament\Resources\Sales\Opportunities\OpportunityResource::class;
    $list = fn ($tab = null, $filters = []) => $opp::getUrl('index', array_filter(['tab' => $tab, 'filters' => $filters ?: null]));
    $sub = 'font-size:12px;color:#6b7280';
    $row = 'display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-bottom:1px solid rgba(127,127,127,.12);font-size:13px';
    $tile = $s['card'].';text-decoration:none;color:inherit';
    $maxStage = max(1, collect($d['stages'])->max('amount'));
    $maxMonth = max(1, collect($d['monthly'])->max('won'));
    $f = $d['forecast'];
    $fTotal = max(1, $f['won'] + $f['commit'] + $f['best_case'] + $f['pipeline']);
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    {{-- KPI tiles --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
        <a href="{{ $list('open') }}" style="{{ $tile }}"><div style="{{ $s['lab'] }}">Open pipeline</div><div style="{{ $s['val'] }};font-size:26px">{{ $money($d['pipeline']) }}</div><div style="{{ $sub }}">{{ $d['open_count'] }} deal(s) · weighted {{ $money($d['weighted']) }}</div></a>
        <a href="{{ $list('won') }}" style="{{ $tile }}"><div style="{{ $s['lab'] }}">Won this month</div><div style="{{ $s['val'] }};font-size:26px">{{ $money($d['won_month']) }}</div><div style="{{ $sub }}">{{ $d['won_month_count'] }} deal(s)</div></a>
        <a href="{{ $list('month') }}" style="{{ $tile }}"><div style="{{ $s['lab'] }}">Closing this month</div><div style="{{ $s['val'] }};font-size:26px">{{ $money($d['closing_amount']) }}</div><div style="{{ $sub }}">{{ $d['closing_count'] }} deal(s)@if ($d['overdue']) · <span style="color:#dc2626;font-weight:700">{{ $d['overdue'] }} past the close date</span>@endif</div></a>
        <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">Win rate · 90 days</div><div style="{{ $s['val'] }};font-size:26px">{{ $d['win_rate'] === null ? '—' : $d['win_rate'].'%' }}</div><div style="{{ $sub }}">Won ÷ (won + lost)</div></div>
        <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">Average deal · 90 days</div><div style="{{ $s['val'] }};font-size:26px">{{ $d['avg_deal'] === null ? '—' : $money($d['avg_deal']) }}</div><div style="{{ $sub }}">{{ $d['cycle_days'] === null ? 'No deals won yet' : 'Takes about '.$d['cycle_days'].' day(s) to close' }}</div></div>
        @if ($d['manager'])
            <a href="{{ \App\Filament\Resources\Sales\Approvals\ApprovalResource::getUrl('index') }}" style="{{ $tile }}"><div style="{{ $s['lab'] }}">Discounts to approve</div><div style="{{ $s['val'] }};font-size:26px;{{ $d['approvals'] ? 'color:#d97706' : '' }}">{{ $d['approvals'] }}</div><div style="{{ $sub }}">Waiting for you</div></a>
        @else
            <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">My discount requests</div><div style="{{ $s['val'] }};font-size:26px">{{ $d['my_waiting'] }}</div><div style="{{ $sub }}">Waiting for a manager</div></div>
        @endif
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px">
        {{-- This month's forecast --}}
        <div style="{{ $s['panel'] }}">
            <div style="font-weight:800;margin-bottom:4px">This month's forecast</div>
            <div style="{{ $sub }};margin-bottom:10px">Won so far, plus open deals closing this month by how sure we are.</div>
            @foreach ([['Won', $f['won'], '#16a34a', $f['won']], ['+ Commit', $f['commit'], '#f59e0b', $f['won'] + $f['commit']], ['+ Best case', $f['best_case'], '#a78bfa', $f['won'] + $f['commit'] + $f['best_case']], ['+ Pipeline', $f['pipeline'], '#94a3b8', $f['won'] + $f['commit'] + $f['best_case'] + $f['pipeline']]] as [$label, $v, $c, $cum])
                <div style="margin-bottom:8px" title="{{ $label }}: {{ $money($v) }} · running total {{ $money($cum) }}">
                    <div style="display:flex;justify-content:space-between;font-size:13px"><span>{{ $label }} <span style="color:#6b7280">{{ $money($v) }}</span></span><b style="font-variant-numeric:tabular-nums">{{ $money($cum) }}</b></div>
                    <div style="height:8px;background:rgba(127,127,127,.12);border-radius:4px;margin-top:3px;overflow:hidden"><div style="height:100%;width:{{ round($cum / $fTotal * 100, 1) }}%;background:{{ $c }};border-radius:4px"></div></div>
                </div>
            @endforeach
        </div>

        {{-- Pipeline by stage --}}
        <div style="{{ $s['panel'] }}">
            <div style="font-weight:800;margin-bottom:10px">Open pipeline by stage</div>
            @forelse ($d['stages'] as $st)
                <div style="margin-bottom:8px" title="{{ $st['name'] }}: {{ $st['count'] }} deal(s), {{ $money($st['amount']) }}, weighted {{ $money($st['weighted']) }}">
                    <div style="display:flex;justify-content:space-between;font-size:13px"><span>{{ $st['name'] }} <span style="color:#6b7280">· {{ $st['count'] }}</span></span><span style="font-variant-numeric:tabular-nums">{{ $money($st['amount']) }}</span></div>
                    <div style="height:8px;background:rgba(127,127,127,.12);border-radius:4px;margin-top:3px;overflow:hidden"><div style="height:100%;width:{{ $st['amount'] ? max(2, round($st['amount'] / $maxStage * 100)) : 0 }}%;background:{{ $st['color'] }};border-radius:4px"></div></div>
                </div>
            @empty
                <div style="{{ $sub }}">No stages set up.</div>
            @endforelse
        </div>

        {{-- Won by month --}}
        <div style="{{ $s['panel'] }}">
            <div style="font-weight:800;margin-bottom:10px">Won by month</div>
            <div style="display:flex;align-items:flex-end;gap:10px;height:150px;border-bottom:1px solid rgba(127,127,127,.3);padding-top:6px">
                @foreach ($d['monthly'] as $mo)
                    <div style="flex:1;display:flex;align-items:flex-end;justify-content:center;height:100%" title="{{ $mo['label'] }}: {{ $money($mo['won']) }}">
                        <div style="width:60%;max-width:28px;background:{{ $BAR }};border-radius:4px 4px 0 0;height:{{ $mo['won'] ? max(3, round($mo['won'] / $maxMonth * 100)) : 0 }}%"></div>
                    </div>
                @endforeach
            </div>
            <div style="display:flex;gap:10px;margin-top:4px">
                @foreach ($d['monthly'] as $mo)<div style="flex:1;text-align:center;font-size:11px;color:#6b7280">{{ $mo['label'] }}</div>@endforeach
            </div>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px">
        {{-- Closing soon --}}
        <div style="{{ $s['panel'] }}">
            <div style="font-weight:800;margin-bottom:6px">Closing this month (and overdue)</div>
            @forelse ($d['closing'] as $o)
                <div style="{{ $row }}">
                    <span><a href="{{ $opp::getUrl('edit', ['record' => $o->id]) }}" style="font-weight:700">{{ $o->name }}</a>
                        <span style="color:#6b7280"> · {{ $o->customer?->name }} · {{ $o->stage?->name }}@if ($d['manager']) · {{ $o->owner?->name }}@endif</span></span>
                    <span style="white-space:nowrap;font-variant-numeric:tabular-nums"><span style="{{ $o->isOverdue() ? 'color:#dc2626;font-weight:700' : 'color:#6b7280' }}">{{ $o->close_date?->format('j M') }}</span> · <b>{{ $money($o->amount) }}</b></span>
                </div>
            @empty
                <div style="{{ $sub }}">Nothing closing this month.</div>
            @endforelse
        </div>
        @if ($d['manager'])
            <div style="{{ $s['panel'] }}">
                <div style="font-weight:800;margin-bottom:6px">Top sellers this month</div>
                @forelse ($d['leaders'] as $i => $l)
                    <div style="{{ $row }}"><span>{{ $i + 1 }}. {{ $l['name'] }} <span style="color:#6b7280">· {{ $l['count'] }} won</span></span><b style="font-variant-numeric:tabular-nums">{{ $money($l['amount']) }}</b></div>
                @empty
                    <div style="{{ $sub }}">No deals won this month yet.</div>
                @endforelse
            </div>
        @endif
    </div>
</div>
</x-filament-panels::page>
