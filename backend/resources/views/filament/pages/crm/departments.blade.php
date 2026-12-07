<x-filament-panels::page>
@php
    $money = fn ($v) => 'R '.number_format((float) $v, 0, '.', ' ');
    $leadsUrl = fn (array $f = []) => \App\Filament\Resources\Crm\Leads\LeadResource::getUrl('index', ['filters' => ['department_id' => ['value' => $d?->id]] + $f]);
    $tasksUrl = fn (array $f = []) => \App\Filament\Resources\Crm\Tasks\TaskResource::getUrl('index', ['filters' => ['department_id' => ['value' => $d?->id], 'mine' => ['isActive' => false]] + $f]);
    $sub = 'font-size:12.5px;color:#71717a';
    $th = 'text-align:left;font-size:12px;font-weight:600;color:#71717a;padding:8px 10px;border-bottom:1px solid rgba(113,113,122,.2)';
    $td = 'padding:9px 10px;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px;vertical-align:top';
@endphp
<div style="display:flex;flex-direction:column;gap:18px">
    {{-- Department pills --}}
    @if ($all->count() > 1)
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            @foreach ($all as $o)
                <a href="{{ \App\Filament\Pages\Crm\DepartmentWorkspacePage::getUrl(['dept' => $o->id]) }}"
                   style="display:inline-flex;align-items:center;gap:7px;padding:7px 14px;border-radius:999px;font-size:13px;font-weight:600;text-decoration:none;
                          {{ $d && $o->id === $d->id ? 'background:'.$o->color.';color:#fff;border:1px solid '.$o->color : 'border:1px solid rgba(113,113,122,.3);color:inherit' }}">
                    <span style="width:8px;height:8px;border-radius:50%;background:{{ $d && $o->id === $d->id ? '#fff' : $o->color }}"></span>{{ $o->name }}
                </a>
            @endforeach
        </div>
    @endif

    @if (! $d)
        <div class="pa-chart-card" style="padding:18px">You are not in a department yet. A CRM admin can add you under CRM setup → Departments.</div>
    @else
        <div style="{{ $sub }}">
            Head: <b style="color:inherit">{{ $d->head?->name ?? 'not set' }}</b>
            · {{ $d->members->count() }} officer(s)
            @if ($d->segments)
                · Looks after {{ collect($d->segments)->map(fn ($s) => \App\Services\Crm\Crm::SEGMENTS[$s] ?? $s)->implode(', ') }}
            @endif
        </div>

        {{-- KPI tiles --}}
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px">
            <x-pa.kpi label="Open leads" :value="(string) $w['open_leads']" tone="blue" icon="heroicon-o-user-plus" :href="$leadsUrl()"
                      :note="$w['new_leads'].' new this month'" />
            <x-pa.kpi label="Not contacted in 14 days" :value="(string) $w['stale']" tone="amber" icon="heroicon-o-clock" :href="$leadsUrl(['stale' => ['isActive' => true]])"
                      :note="$w['stale'] ? 'Needs a call or visit' : 'All followed up'" />
            <x-pa.kpi label="Won this month" :value="$money($w['won_month'])" tone="red" icon="heroicon-o-trophy"
                      :note="$w['converted'].' lead(s) became customers'" />
            <x-pa.kpi label="Open pipeline" :value="$money($w['pipeline'])" tone="teal" icon="heroicon-o-funnel" note="Open deals from this department's leads" />
            <x-pa.kpi label="Open tasks" :value="(string) $w['open_tasks']" tone="violet" icon="heroicon-o-clipboard-document-check" :href="$tasksUrl()"
                      :note="$w['overdue'].' overdue · '.$w['done_month'].' done this month'" />
            <x-pa.kpi label="Escalations" :value="(string) $w['escalations']" tone="red" icon="heroicon-o-exclamation-triangle"
                      :href="$tasksUrl(['escalated' => ['isActive' => true]])" :note="$w['escalations'] ? 'Waiting for management' : 'None open'" />
        </div>

        @if ($w['onboarding'])
            @php $pa = \App\Filament\Resources\ProviderApplications\ProviderApplicationResource::class; @endphp
            <div class="pa-chart-card">
                <div class="pa-chart-head"><div><div class="pa-chart-title">Provider onboarding</div><div class="pa-chart-sub">Two-stage gate: an officer completes intake, a different authorised person verifies and approves.</div></div></div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
                    <x-pa.kpi label="Stage 1 · Intake" :value="(string) $w['onboarding']['intake']" tone="amber" icon="heroicon-o-inbox-arrow-down"
                              :href="$pa::canViewAny() ? $pa::getUrl('index', ['filters' => ['gate' => ['value' => 'intake']]]) : null" note="Documents and checklist" />
                    <x-pa.kpi label="Stage 2 · Verification" :value="(string) $w['onboarding']['verification']" tone="blue" icon="heroicon-o-shield-check"
                              :href="$pa::canViewAny() ? $pa::getUrl('index', ['filters' => ['gate' => ['value' => 'verification']]]) : null" note="Register checks and approval" />
                    <x-pa.kpi label="Went live this month" :value="(string) $w['onboarding']['approved_month']" tone="teal" icon="heroicon-o-check-badge" note="Approved providers" />
                </div>
            </div>
        @endif

        <div style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px" class="pa-dash-row">
            {{-- Pipeline by stage --}}
            <div class="pa-chart-card">
                <div class="pa-chart-head"><div><div class="pa-chart-title">Pipeline</div><div class="pa-chart-sub">Open leads by stage</div></div></div>
                @php $maxStage = max(1, collect($w['stages'])->max('count')); @endphp
                @forelse ($w['stages'] as $s)
                    <div style="display:grid;grid-template-columns:140px 1fr 36px;align-items:center;gap:10px;padding:5px 0;font-size:13px">
                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $s['name'] }}</span>
                        <span style="height:10px;border-radius:0 4px 4px 0;background:{{ $s['color'] ?: '#257de0' }};width:{{ $s['count'] ? max(2, round($s['count'] / $maxStage * 100)) : 0 }}%"></span>
                        <span style="text-align:right;font-variant-numeric:tabular-nums">{{ $s['count'] }}</span>
                    </div>
                @empty
                    <div style="{{ $sub }}">No lead stages set up.</div>
                @endforelse
            </div>

            {{-- Officers --}}
            <div class="pa-chart-card">
                <div class="pa-chart-head"><div><div class="pa-chart-title">Officers</div><div class="pa-chart-sub">Open leads and tasks per person</div></div></div>
                <table style="width:100%;border-collapse:collapse">
                    <thead><tr><th style="{{ $th }}">Name</th><th style="{{ $th }};text-align:right">Leads</th><th style="{{ $th }};text-align:right">Tasks</th><th style="{{ $th }};text-align:right">Overdue</th></tr></thead>
                    <tbody>
                    @forelse ($w['members'] as $m)
                        <tr>
                            <td style="{{ $td }}">{{ $m['user']->name }} @if ($m['head'])<span style="font-size:11px;font-weight:600;color:{{ $d->color }};margin-left:4px">HEAD</span>@endif</td>
                            <td style="{{ $td }};text-align:right">{{ $m['leads'] }}</td>
                            <td style="{{ $td }};text-align:right">{{ $m['tasks'] }}</td>
                            <td style="{{ $td }};text-align:right;{{ $m['overdue'] ? 'color:#D0211C;font-weight:600' : '' }}">{{ $m['overdue'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="{{ $td }};color:#71717a">No officers yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px" class="pa-dash-row">
            {{-- Tasks --}}
            <div class="pa-chart-card">
                <div class="pa-chart-head"><div><div class="pa-chart-title">Tasks</div><div class="pa-chart-sub">Escalated first, then by due date</div></div>
                    <a href="{{ $tasksUrl() }}" style="font-size:13px;color:#257de0">All tasks</a></div>
                @forelse ($w['task_list'] as $t)
                    <div style="display:flex;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px">
                        <div style="min-width:0">
                            <div style="font-weight:600">
                                @if ($t->escalation_status === 'open')<span style="color:#D0211C" title="{{ $t->escalation_reason }}">⚠ Escalated ·</span>@endif
                                {{ $t->title }}
                            </div>
                            <div style="{{ $sub }}">{{ $t->assignee?->name ?? 'Nobody' }}</div>
                        </div>
                        <div style="white-space:nowrap;{{ $t->isOverdue() ? 'color:#D0211C;font-weight:600' : 'color:#71717a' }}">{{ $t->due_date?->format('j M') ?? '—' }}</div>
                    </div>
                @empty
                    <div style="{{ $sub }}">No open tasks.</div>
                @endforelse
            </div>

            {{-- Recent leads --}}
            <div class="pa-chart-card">
                <div class="pa-chart-head"><div><div class="pa-chart-title">Latest leads</div><div class="pa-chart-sub">Newest first</div></div>
                    <a href="{{ $leadsUrl() }}" style="font-size:13px;color:#257de0">All leads</a></div>
                @forelse ($w['recent_leads'] as $l)
                    <div style="display:flex;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid rgba(113,113,122,.12);font-size:13px">
                        <div style="min-width:0">
                            <div style="font-weight:600">{{ $l->label() }}</div>
                            <div style="{{ $sub }}">{{ $l->assignee?->name ?? 'Unassigned' }} · {{ $l->created_at->format('j M') }}</div>
                        </div>
                        <div style="white-space:nowrap;color:#71717a">{{ $l->stateLabel() }}</div>
                    </div>
                @empty
                    <div style="{{ $sub }}">No leads yet.</div>
                @endforelse
            </div>
        </div>
    @endif
</div>
</x-filament-panels::page>
