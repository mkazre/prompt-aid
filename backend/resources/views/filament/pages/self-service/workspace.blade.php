<x-filament-panels::page>
@php
    $card = 'border:1px solid rgba(127,127,127,.18);border-radius:14px;padding:14px 16px;display:block';
    $lab = 'font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6b7280';
    $big = 'font-size:24px;font-weight:800;margin-top:2px;font-variant-numeric:tabular-nums';
    $m = fn ($v) => \App\Filament\Resources\Accounting\Support\Acc::money($v);
    $d = fn ($v) => \App\Services\Hr\LeaveService::fmt((float) $v);
    $url = fn ($cls) => $cls::getUrl();
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="font-size:15px;color:#6b7280">Hi {{ $e->preferred_name ?: $e->first_name ?: $e->name }}@if ($manager) · you report to <b>{{ $manager->name }}</b>@endif</div>

    @if ($approvals && array_sum($approvals) > 0)
        <a href="{{ $url(\App\Filament\Pages\SelfService\Approvals::class) }}" style="{{ $card }};border-color:rgba(183,121,31,.5);background:rgba(242,194,0,.08)">
            <div style="font-weight:800">{{ array_sum($approvals) }} waiting for your approval</div>
            <div style="font-size:13px;color:#6b7280">{{ collect(['leave' => 'leave', 'timesheets' => 'timesheets', 'claims' => 'expense claims', 'bank' => 'bank changes'])->filter(fn ($l, $k) => ($approvals[$k] ?? 0) > 0)->map(fn ($l, $k) => $approvals[$k].' '.$l)->implode(' · ') }}</div>
        </a>
    @endif

    @foreach ($todo as $t)
        <a href="{{ $t['url'] }}" style="{{ $card }};border-color:rgba(37,125,224,.45);background:rgba(37,125,224,.06)">
            <span style="font-weight:800">{{ $t['n'] }}</span> {{ $t['label'] }} →
        </a>
    @endforeach

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
        @foreach ($balances as $b)
            <a href="{{ $url(\App\Filament\Pages\SelfService\MyLeave::class) }}" style="{{ $card }};border-left:4px solid {{ $b['type']->color ?: '#1F4E7A' }}">
                <div style="{{ $lab }}">{{ $b['type']->name }}</div>
                <div style="{{ $big }}">{{ $d($b['available']) }} <span style="font-size:13px;color:#6b7280;font-weight:600">days</span></div>
                @if ($b['pending'] > 0)<div style="font-size:12px;color:#B7791F">{{ $d($b['pending']) }} awaiting approval</div>@endif
            </a>
        @endforeach
        <a href="{{ $url(\App\Filament\Pages\SelfService\MyPayslips::class) }}" style="{{ $card }}">
            <div style="{{ $lab }}">Latest payslip</div>
            @if ($lastSlip)
                <div style="{{ $big }};color:#D0211C">{{ $m($lastSlip->net) }}</div>
                <div style="font-size:12px;color:#6b7280">{{ $lastSlip->run->label() }} · paid {{ $lastSlip->run->pay_date->format('j M') }}</div>
            @else
                <div style="font-size:14px;margin-top:6px;color:#6b7280">None yet</div>
            @endif
        </a>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:12px">
        <div style="{{ $card }}">
            <div style="{{ $lab }}">Coming up</div>
            @forelse ($upcoming as $r)
                <div style="display:flex;justify-content:space-between;gap:8px;padding:6px 0;border-bottom:1px solid rgba(127,127,127,.1);font-size:14px">
                    <span><b>{{ $r->type?->name }}</b> · {{ $r->period() }}</span>
                    <span style="color:{{ $r->status === 'approved' ? '#1F7A4C' : '#B7791F' }};font-weight:700;font-size:12px">{{ $r->status === 'approved' ? 'Approved' : 'Waiting' }}</span>
                </div>
            @empty
                <div style="font-size:14px;color:#6b7280;margin-top:6px">No leave booked.</div>
            @endforelse
            @foreach ($holidays as $date => $name)
                <div style="font-size:13px;color:#6b7280;padding-top:6px">{{ \Illuminate\Support\Carbon::parse($date)->format('D j M') }} · {{ $name }}</div>
            @endforeach
        </div>
        <div style="{{ $card }}">
            <div style="{{ $lab }}">Quick links</div>
            <div style="display:flex;flex-direction:column;gap:8px;margin-top:8px;font-weight:700">
                <a href="{{ $url(\App\Filament\Pages\SelfService\MyLeave::class) }}" style="color:#D0211C">Apply for leave →</a>
                <a href="{{ $url(\App\Filament\Pages\SelfService\MyTimesheets::class) }}" style="color:#D0211C">Timesheets{{ $sheetsOpen ? ' ('.$sheetsOpen.' not submitted)' : '' }} →</a>
                <a href="{{ $url(\App\Filament\Pages\SelfService\MyClaims::class) }}" style="color:#D0211C">Expense claims{{ $claimsOpen ? ' ('.$claimsOpen.' open)' : '' }} →</a>
                <a href="{{ $url(\App\Filament\Pages\SelfService\MyProfile::class) }}" style="color:#D0211C">My details & bank account →</a>
                @if (\App\Filament\Pages\SelfService\MyPerformance::canAccess())<a href="{{ $url(\App\Filament\Pages\SelfService\MyPerformance::class) }}" style="color:#D0211C">Goals & performance reviews →</a>@endif
                @if (\App\Filament\Pages\SelfService\MyTraining::canAccess())<a href="{{ $url(\App\Filament\Pages\SelfService\MyTraining::class) }}" style="color:#D0211C">My training & certificates →</a>@endif
                @if (\App\Filament\Pages\SelfService\MyHrMatters::canAccess())<a href="{{ $url(\App\Filament\Pages\SelfService\MyHrMatters::class) }}" style="color:#D0211C">Raise a grievance / HR matters →</a>@endif
            </div>
        </div>
    </div>
</div>
</x-filament-panels::page>
