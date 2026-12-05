<x-filament-panels::page>
@php
    $s = \App\Filament\Pages\Payroll\PayrollPage::styles();
    $NEW = '#257de0'; $WON = '#f47230'; $BAR = '#257de0';
    $R = fn ($cls, $q = []) => $cls::getUrl('index', $q);
    $maxMonth = max(1, collect($d['monthly'])->max(fn ($r) => max($r['new'], $r['won'])));
    $maxStage = max(1, collect($d['stages'])->max('count'));
    $maxSource = max(1, collect($d['sources'])->max('leads'));
    $money = fn ($v) => \App\Services\Crm\Crm::money($v);
    $sub = 'font-size:12px;color:#6b7280';
    $row = 'display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-bottom:1px solid rgba(127,127,127,.12);font-size:13px';
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    {{-- KPI tiles --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
        <a href="{{ $leadsUrl }}" style="{{ $s['card'] }};text-decoration:none;color:inherit"><div style="{{ $s['lab'] }}">Open leads</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['open_leads'] }}</div><div style="{{ $sub }}">{{ $money($d['pipeline']) }} in the pipeline</div></a>
        <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">This month</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['new_month'] }} <span style="font-size:14px;color:#6b7280">new</span> · {{ $d['won_month'] }} <span style="font-size:14px;color:#6b7280">won</span></div></div>
        <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">Win rate · 90 days</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['win_rate'] === null ? '—' : $d['win_rate'].'%' }}</div><div style="{{ $sub }}">Won ÷ (won + lost)</div></div>
        <a href="{{ $R(\App\Filament\Resources\Crm\Proposals\ProposalResource::class, ['filters' => ['open' => ['isActive' => true]]]) }}" style="{{ $s['card'] }};text-decoration:none;color:inherit"><div style="{{ $s['lab'] }}">Proposals out</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['proposals_open'] }}</div><div style="{{ $sub }}">{{ $money($d['proposals_open_value']) }} waiting for an answer</div></a>
        <div style="{{ $s['card'] }}"><div style="{{ $s['lab'] }}">Accepted this month</div><div style="{{ $s['val'] }};font-size:28px">{{ $money($d['accepted_month']) }}</div></div>
        <a href="{{ $R(\App\Filament\Resources\Crm\Contracts\ContractResource::class, ['filters' => ['active' => ['isActive' => true]]]) }}" style="{{ $s['card'] }};text-decoration:none;color:inherit"><div style="{{ $s['lab'] }}">Contracts in force</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['contracts_active'] }}</div><div style="{{ $sub }}">{{ $d['customers'] }} active customers @if ($d['awaiting_signature']) · {{ $d['awaiting_signature'] }} awaiting signature @endif</div></a>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px">
        {{-- New vs won by month --}}
        <div style="{{ $s['panel'] }}">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px">
                <div style="font-weight:800">New and won leads by month</div>
                <div style="display:flex;gap:12px;font-size:12px;color:#374151">
                    <span><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:{{ $NEW }};margin-right:4px"></span>New</span>
                    <span><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:{{ $WON }};margin-right:4px"></span>Won</span>
                </div>
            </div>
            <div style="display:flex;align-items:flex-end;gap:6px;height:150px;border-bottom:1px solid rgba(127,127,127,.3);padding-top:6px">
                @foreach ($d['monthly'] as $mo)
                    <div style="flex:1;display:flex;align-items:flex-end;justify-content:center;gap:2px;height:100%" title="{{ $mo['label'] }}: {{ $mo['new'] }} new, {{ $mo['won'] }} won">
                        <div style="width:42%;max-width:14px;background:{{ $NEW }};border-radius:4px 4px 0 0;height:{{ $mo['new'] ? max(3, round($mo['new'] / $maxMonth * 100)) : 0 }}%"></div>
                        <div style="width:42%;max-width:14px;background:{{ $WON }};border-radius:4px 4px 0 0;height:{{ $mo['won'] ? max(3, round($mo['won'] / $maxMonth * 100)) : 0 }}%"></div>
                    </div>
                @endforeach
            </div>
            <div style="display:flex;gap:6px;margin-top:4px">
                @foreach ($d['monthly'] as $i => $mo)
                    <div style="flex:1;text-align:center;font-size:10px;color:#6b7280">{{ $i % 2 === 0 ? $mo['label'] : '' }}</div>
                @endforeach
            </div>
        </div>

        {{-- Pipeline by stage --}}
        <div style="{{ $s['panel'] }}">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
                <div style="font-weight:800">Open leads by stage</div>
                <a href="{{ \App\Filament\Pages\Crm\LeadBoardPage::getUrl() }}" style="font-size:12px;color:#D0211C;font-weight:600">Board →</a>
            </div>
            @forelse ($d['stages'] as $st)
                <div style="display:grid;grid-template-columns:130px 1fr 120px;gap:8px;align-items:center;padding:3px 0;font-size:13px" title="{{ $st['name'] }}: {{ $st['count'] }} leads, {{ $money($st['value']) }}">
                    <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:{{ $st['color'] }};margin-right:6px"></span>{{ $st['name'] }}</span>
                    <span style="background:rgba(127,127,127,.08);border-radius:4px;height:14px;display:block"><span style="display:block;height:14px;border-radius:0 4px 4px 0;background:{{ $BAR }};width:{{ $st['count'] ? max(2, round($st['count'] / $maxStage * 100)) : 0 }}%"></span></span>
                    <span style="text-align:right;font-variant-numeric:tabular-nums;color:#374151">{{ $st['count'] }} <span style="color:#6b7280">· {{ $money($st['value']) }}</span></span>
                </div>
            @empty
                <div style="{{ $sub }}">No stages set up.</div>
            @endforelse
            @if ($d['stale'])
                <div style="margin-top:10px;font-size:13px"><a href="{{ $R(\App\Filament\Resources\Crm\Leads\LeadResource::class, ['filters' => ['stale' => ['isActive' => true]]]) }}" style="color:#b45309;font-weight:600">⚠ {{ $d['stale'] }} {{ $d['stale'] === 1 ? 'lead has' : 'leads have' }} not been contacted for a while →</a></div>
            @endif
        </div>
    </div>

    @if ($d['cred_ready'] ?? false)
    {{-- Credentials, portal and business support --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
        <a href="{{ \App\Filament\Resources\Crm\Credentials\CredentialResource::getUrl('index', ['filters' => ['status' => ['value' => 'pending']]]) }}" style="{{ $s['card'] }};text-decoration:none;color:inherit"><div style="{{ $s['lab'] }}">Documents to check</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['cred_pending'] }}</div><div style="{{ $sub }}">uploaded in the business portal</div></a>
        <a href="{{ \App\Filament\Resources\Crm\Credentials\CredentialResource::getUrl('index', ['filters' => ['status' => ['value' => 'attention']]]) }}" style="{{ $s['card'] }};text-decoration:none;color:inherit"><div style="{{ $s['lab'] }}">Credentials</div><div style="{{ $s['val'] }};font-size:28px;{{ $d['cred_expired'] ? 'color:#dc2626' : '' }}">{{ $d['cred_expired'] }} <span style="font-size:14px;color:#6b7280">expired</span></div><div style="{{ $sub }}">{{ $d['cred_expiring'] }} expiring soon</div></a>
        <a href="{{ \App\Filament\Resources\SupportTickets\SupportTicketResource::getUrl('index', ['filters' => ['business' => ['value' => '1']]]) }}" style="{{ $s['card'] }};text-decoration:none;color:inherit"><div style="{{ $s['lab'] }}">Business tickets</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['biz_tickets'] }}</div><div style="{{ $sub }}">waiting for us · {{ $d['portal_users'] }} portal users</div></a>
    </div>
    @endif

    {{-- Projects and work --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
        <a href="{{ \App\Filament\Resources\Crm\Projects\ProjectResource::getUrl('index') }}" style="{{ $s['card'] }};text-decoration:none;color:inherit"><div style="{{ $s['lab'] }}">Open projects</div><div style="{{ $s['val'] }};font-size:28px">{{ $d['projects_open'] }}</div><div style="{{ $sub }}">{{ $d['projects_late'] ? $d['projects_late'].' past deadline' : 'none past deadline' }}</div></a>
        <a href="{{ \App\Filament\Resources\Crm\Projects\ProjectResource::getUrl('index', ['filters' => ['unbilled' => ['isActive' => true]]]) }}" style="{{ $s['card'] }};text-decoration:none;color:inherit"><div style="{{ $s['lab'] }}">Time not yet invoiced</div><div style="{{ $s['val'] }};font-size:28px">{{ $money($d['unbilled_value']) }}</div><div style="{{ $sub }}">{{ \App\Models\Crm\TimeEntry::format($d['unbilled_minutes']) }} hours on hourly projects</div></a>
        <a href="{{ \App\Filament\Resources\Crm\Time\TimeEntryResource::getUrl('index') }}" style="{{ $s['card'] }};text-decoration:none;color:inherit"><div style="{{ $s['lab'] }}">My time this week</div><div style="{{ $s['val'] }};font-size:28px">{{ \App\Models\Crm\TimeEntry::format($d['my_week_minutes']) }}</div><div style="{{ $sub }}">hours logged</div></a>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px">
        {{-- My tasks --}}
        <div style="{{ $s['panel'] }}">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
                <div style="font-weight:800">My tasks</div>
                <a href="{{ \App\Filament\Pages\Crm\TaskBoardPage::getUrl() }}" style="font-size:12px;color:#D0211C;font-weight:600">Board →</a>
            </div>
            @forelse ($d['my_tasks'] as $tk)
                <div style="{{ $row }}">
                    <span><b>{{ $tk->title }}</b> <span style="color:#6b7280">· {{ $tk->context() }}</span></span>
                    <span style="white-space:nowrap;font-weight:700;color:{{ $tk->isOverdue() ? '#C8102E' : '#374151' }}">{{ $tk->due_date ? ($tk->isOverdue() ? '⚠ ' : '').$tk->due_date->format('j M') : '' }}</span>
                </div>
            @empty
                <div style="{{ $sub }}">No open tasks.</div>
            @endforelse
        </div>

        {{-- My follow-ups --}}
        <div style="{{ $s['panel'] }}">
            <div style="font-weight:800;margin-bottom:8px">My follow-ups · next 7 days</div>
            @forelse ($d['reminders'] as $rem)
                <div style="{{ $row }};align-items:center">
                    <span><b>{{ $rem->subjectLabel() }}</b> · {{ $rem->note }}</span>
                    <span style="display:flex;gap:8px;align-items:center;white-space:nowrap">
                        <span style="font-weight:700;color:{{ $rem->remind_at->isPast() ? '#C8102E' : '#374151' }}">{{ $rem->remind_at->isPast() ? '⚠ ' : '' }}{{ $rem->remind_at->format('j M H:i') }}</span>
                        <button type="button" wire:click="done({{ $rem->id }})" style="font-size:12px;border:1px solid #d1d5db;border-radius:6px;padding:2px 8px">Done</button>
                    </span>
                </div>
            @empty
                <div style="{{ $sub }}">Nothing due. Set a reminder from a lead or a customer.</div>
            @endforelse
        </div>

        {{-- Contracts ending --}}
        <div style="{{ $s['panel'] }}">
            <div style="font-weight:800;margin-bottom:8px">Contracts ending soon</div>
            @forelse ($d['contracts_expiring']->take(10) as $con)
                <a href="{{ \App\Filament\Resources\Crm\Contracts\ContractResource::getUrl('edit', ['record' => $con]) }}" style="{{ $row }};color:inherit;text-decoration:none">
                    <span><b>{{ $con->customer?->name }}</b> · {{ $con->subject }}</span>
                    <span style="white-space:nowrap;font-weight:700">{{ $con->end_date->format('j M Y') }}{{ $con->auto_renew ? ' ↻' : '' }}</span>
                </a>
            @empty
                <div style="{{ $sub }}">No contracts ending in their notice period.</div>
            @endforelse
        </div>

        {{-- Sources --}}
        <div style="{{ $s['panel'] }}">
            <div style="font-weight:800;margin-bottom:8px">Where leads come from · 12 months</div>
            @forelse ($d['sources'] as $src)
                <div style="display:grid;grid-template-columns:130px 1fr 90px;gap:8px;align-items:center;padding:3px 0;font-size:13px" title="{{ $src['name'] }}: {{ $src['leads'] }} leads, {{ $src['won'] }} won">
                    <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $src['name'] }}</span>
                    <span style="background:rgba(127,127,127,.08);border-radius:4px;height:14px;display:block"><span style="display:block;height:14px;border-radius:0 4px 4px 0;background:{{ $BAR }};width:{{ max(2, round($src['leads'] / $maxSource * 100)) }}%"></span></span>
                    <span style="text-align:right;font-variant-numeric:tabular-nums;color:#374151">{{ $src['leads'] }} <span style="color:#6b7280">· {{ $src['won'] }} won</span></span>
                </div>
            @empty
                <div style="{{ $sub }}">No leads yet.</div>
            @endforelse
        </div>
    </div>
</div>
</x-filament-panels::page>
