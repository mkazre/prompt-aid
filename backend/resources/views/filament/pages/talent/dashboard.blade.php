<x-filament-panels::page>
@php
    $s = \App\Filament\Pages\Payroll\PayrollPage::styles();
    $JOIN = '#257de0'; $LEAVE = '#f47230'; $BAR = '#257de0';
    $u = fn ($cls, $q = []) => is_subclass_of($cls, \Filament\Resources\Resource::class) ? $cls::getUrl('index', $q) : $cls::getUrl($q);
    $R = \App\Filament\Resources\Talent::class;
    $maxMonth = max(1, collect($d['monthly'])->max(fn ($r) => max($r['joiners'], $r['leavers'])));
    $hbar = function (array $rows) use ($BAR) {
        $max = max(1, max($rows ?: [1]));
        $total = max(1, array_sum($rows));
        $out = '';
        foreach ($rows as $label => $n) {
            $out .= '<div style="display:grid;grid-template-columns:130px 1fr 64px;gap:8px;align-items:center;padding:3px 0;font-size:13px" title="'.e($label).': '.$n.' ('.round($n / $total * 100).'%)">'
                .'<span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'.e($label).'</span>'
                .'<span style="background:rgba(127,127,127,.08);border-radius:4px;height:14px;display:block"><span style="display:block;height:14px;border-radius:0 4px 4px 0;background:'.$BAR.';width:'.max(2, round($n / $max * 100)).'%"></span></span>'
                .'<span style="text-align:right;font-variant-numeric:tabular-nums;color:#374151">'.$n.' <span style="color:#6b7280">'.round($n / $total * 100).'%</span></span></div>';
        }

        return $out ?: '<div style="color:#6b7280;font-size:13px">No data yet.</div>';
    };
    $kinds = ['probation' => 'Probation', 'contract' => 'Contract', 'permit' => 'Work permit', 'registration' => 'Registration', 'document' => 'Document', 'training' => 'Training'];
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    {{-- KPI tiles --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
        <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">Headcount</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['headcount'] }}</div><div style="font-size:12px;color:#6b7280">Employed today</div></div>
        <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">Joiners · 12 months</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['joiners'] }}</div></div>
        <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">Leavers · 12 months</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['leavers'] }}</div></div>
        <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">Staff turnover</div><div style="{{ $s['val'] }};font-size:28px">{{ rtrim(rtrim(number_format($d['turnover'], 1), '0'), '.') }}%</div><div style="font-size:12px;color:#6b7280">Leavers ÷ average headcount</div></div>
        <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">Average service</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['demographics']['avg_tenure'] }} <span style="font-size:14px;color:#6b7280">yrs</span></div></div>
        <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">Mandatory training</div><div style="{{ $s['val'] }};font-size:28px">{{ rtrim(rtrim(number_format($d['training'], 1), '0'), '.') }}%</div><div style="font-size:12px;color:#6b7280">Up to date</div></div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px">
        {{-- Joiners vs leavers --}}
        <div style="{{ $s['panel'] }}">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px">
                <div style="font-weight:800">Joiners and leavers by month</div>
                <div style="display:flex;gap:12px;font-size:12px;color:#374151">
                    <span><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:{{ $JOIN }};margin-right:4px"></span>Joiners</span>
                    <span><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:{{ $LEAVE }};margin-right:4px"></span>Leavers</span>
                </div>
            </div>
            <div style="display:flex;align-items:flex-end;gap:6px;height:150px;border-bottom:1px solid rgba(127,127,127,.3);padding-top:6px">
                @foreach ($d['monthly'] as $m)
                    <div style="flex:1;display:flex;align-items:flex-end;justify-content:center;gap:2px;height:100%" title="{{ $m['month'] }}: {{ $m['joiners'] }} joined, {{ $m['leavers'] }} left · headcount {{ $m['closing'] }}">
                        <div style="width:42%;max-width:14px;background:{{ $JOIN }};border-radius:4px 4px 0 0;height:{{ $m['joiners'] ? max(3, round($m['joiners'] / $maxMonth * 100)) : 0 }}%"></div>
                        <div style="width:42%;max-width:14px;background:{{ $LEAVE }};border-radius:4px 4px 0 0;height:{{ $m['leavers'] ? max(3, round($m['leavers'] / $maxMonth * 100)) : 0 }}%"></div>
                    </div>
                @endforeach
            </div>
            <div style="display:flex;gap:6px;margin-top:4px">
                @foreach ($d['monthly'] as $i => $m)
                    <div style="flex:1;text-align:center;font-size:10px;color:#6b7280">{{ $i % 2 === 0 ? \Illuminate\Support\Str::before($m['month'], ' ') : '' }}</div>
                @endforeach
            </div>
        </div>

        {{-- Departments --}}
        <div style="{{ $s['panel'] }}">
            <div style="font-weight:800;margin-bottom:10px">Headcount by department</div>
            {!! $hbar($d['departments']) !!}
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px">
        {{-- Needs attention --}}
        <div style="{{ $s['panel'] }}">
            <div style="font-weight:800;margin-bottom:8px">Needs attention · next 60 days</div>
            @forelse (array_slice($d['alerts'], 0, 12) as $a)
                <div style="display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-bottom:1px solid rgba(127,127,127,.12);font-size:13px">
                    <span><b>{{ $a['employee']->name }}</b> · {{ $a['what'] }}</span>
                    <span style="white-space:nowrap;font-weight:700;color:{{ $a['overdue'] ? '#C8102E' : '#374151' }}">{{ $a['overdue'] ? '⚠ ' : '' }}{{ $a['date']->format('j M') }}</span>
                </div>
            @empty
                <div style="color:#6b7280;font-size:13px">Nothing coming up.</div>
            @endforelse
            @if (count($d['alerts']) > 12)<div style="font-size:12px;color:#6b7280;margin-top:6px">and {{ count($d['alerts']) - 12 }} more…</div>@endif
        </div>

        {{-- Today & this week --}}
        <div style="{{ $s['panel'] }}">
            <div style="font-weight:800;margin-bottom:8px">On leave today</div>
            @forelse ($d['on_leave'] as $l)
                <div style="font-size:13px;padding:3px 0"><b>{{ $l->employee?->name }}</b> · {{ $l->type?->name }} until {{ $l->end_date->format('j M') }}</div>
            @empty
                <div style="color:#6b7280;font-size:13px">Everyone is in.</div>
            @endforelse
            <div style="font-weight:800;margin:14px 0 8px">Birthdays & work anniversaries</div>
            @forelse (array_slice($d['celebrations'], 0, 8) as $c)
                <div style="font-size:13px;padding:3px 0">{{ $c['kind'] === 'birthday' ? '🎂' : '🎉' }} <b>{{ $c['employee']->name }}</b> · {{ $c['what'] }} · {{ $c['date']->isToday() ? 'today' : $c['date']->format('D j M') }}</div>
            @empty
                <div style="color:#6b7280;font-size:13px">None in the next two weeks.</div>
            @endforelse
        </div>

        {{-- Pipeline & processes --}}
        <div style="{{ $s['panel'] }}">
            <div style="font-weight:800;margin-bottom:8px">Work in progress</div>
            @php
                $rows = [];
                if ($recruit) {
                    $rows[] = ['Open vacancies', $d['vacancies'], $u(\App\Filament\Resources\Talent\Vacancies\VacancyResource::class)];
                    $rows[] = ['Applicants in the pipeline', $d['applicants'].($d['new_applicants'] ? ' ('.$d['new_applicants'].' new)' : ''), $u(\App\Filament\Resources\Talent\Applicants\JobApplicationResource::class)];
                    $rows[] = ['Interviews in the next 7 days', $d['interviews']->count(), null];
                }
                if ($hr) {
                    $rows[] = ['Onboarding / offboarding open', $d['onboarding'].($d['overdue_tasks'] ? ' · '.$d['overdue_tasks'].' tasks overdue' : ''), $u(\App\Filament\Resources\Talent\Onboarding\ChecklistResource::class)];
                    $rev = $d['reviews'];
                    $rows[] = ['Reviews: self-assessment / manager', ($rev['self'] ?? 0).' / '.($rev['manager'] ?? 0), $u(\App\Filament\Resources\Talent\Reviews\ReviewResource::class)];
                    $rows[] = ['Reviews waiting for calibration', $rev['calibration'] ?? 0, $u(\App\Filament\Resources\Talent\Reviews\ReviewResource::class)];
                }
                if ($cases) {
                    $rows[] = ['Open disciplinary cases', $d['cases'], $u(\App\Filament\Resources\Talent\Discipline\DisciplinaryCaseResource::class)];
                    $rows[] = ['Valid warnings on file', $d['warnings'], null];
                    $rows[] = ['Open grievances', $d['grievances'], $u(\App\Filament\Resources\Talent\Grievances\GrievanceResource::class)];
                }
            @endphp
            @foreach ($rows as [$label, $value, $link])
                <div style="display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-bottom:1px solid rgba(127,127,127,.12);font-size:13px">
                    @if ($link)<a href="{{ $link }}" style="color:#D0211C;font-weight:600">{{ $label }}</a>@else<span>{{ $label }}</span>@endif
                    <b style="font-variant-numeric:tabular-nums">{{ $value }}</b>
                </div>
            @endforeach
            @if ($recruit && $d['interviews']->isNotEmpty())
                <div style="margin-top:10px;font-size:12px;color:#6b7280">
                    @foreach ($d['interviews']->take(5) as $i)
                        <div>{{ $i->scheduled_at->format('D j M H:i') }} · {{ $i->application?->name }} ({{ $i->application?->vacancy?->title }})</div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Workforce profile --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px">
        <div style="{{ $s['panel'] }}"><div style="font-weight:800;margin-bottom:10px">Gender</div>{!! $hbar($d['demographics']['gender']) !!}</div>
        <div style="{{ $s['panel'] }}"><div style="font-weight:800;margin-bottom:10px">Age</div>{!! $hbar($d['demographics']['age']) !!}</div>
        <div style="{{ $s['panel'] }}"><div style="font-weight:800;margin-bottom:10px">Length of service</div>{!! $hbar($d['demographics']['tenure']) !!}</div>
    </div>
    <div style="font-size:12px;color:#6b7280">Detailed tables and downloads: HR reports. Race and disability are in Employment equity (EEA2 / EEA4).</div>
</div>
</x-filament-panels::page>
