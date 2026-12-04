<x-filament-panels::page>
@php
    $m = fn ($v) => \App\Filament\Resources\Accounting\Support\Acc::money($v);
    $card = 'border:1px solid rgba(127,127,127,.18);border-radius:14px;padding:14px 16px';
    $lab = 'font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6b7280';
    $val = 'font-size:20px;font-weight:800;margin-top:4px;font-variant-numeric:tabular-nums';
    $status = $run->status === 'finalised' ? ($run->salaries_paid_at ? ['Paid', '#1F7A4C'] : ['Finalised', '#1F4E7A']) : ['Draft', '#B7791F'];
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px">
        <div style="{{ $card }}"><div style="{{ $lab }}">Status</div><div style="{{ $val }};color:{{ $status[1] }}">{{ $status[0] }}</div>
            <div style="font-size:12px;color:#6b7280">{{ $count }} {{ \Illuminate\Support\Str::plural('person', $count) }}</div></div>
        <div style="{{ $card }}"><div style="{{ $lab }}">Gross pay</div><div style="{{ $val }}">{{ $m($run->total_gross) }}</div></div>
        <div style="{{ $card }}"><div style="{{ $lab }}">PAYE</div><div style="{{ $val }}">{{ $m($run->total_paye) }}</div>
            @if ($run->total_eti > 0)<div style="font-size:12px;color:#1F7A4C">ETI {{ $m($run->total_eti) }}</div>@endif</div>
        <div style="{{ $card }}"><div style="{{ $lab }}">UIF · SDL</div><div style="{{ $val }}">{{ $m($run->total_uif + $run->total_sdl) }}</div>
            <div style="font-size:12px;color:#6b7280">UIF {{ $m($run->total_uif) }} · SDL {{ $m($run->total_sdl) }}</div></div>
        <div style="{{ $card }}"><div style="{{ $lab }}">Net pay</div><div style="{{ $val }};color:#D0211C">{{ $m($run->total_net) }}</div></div>
        <div style="{{ $card }}"><div style="{{ $lab }}">Cost to company</div><div style="{{ $val }}">{{ $m($employerCost) }}</div>
            @if ($run->total_employer > 0)<div style="font-size:12px;color:#6b7280">incl. contributions {{ $m($run->total_employer) }}</div>@endif</div>
    </div>

    @if ($warnings->isNotEmpty())
        <div style="border:1px solid rgba(183,121,31,.45);background:rgba(183,121,31,.07);border-radius:14px;padding:12px 16px">
            <div style="font-weight:800;color:#B7791F;margin-bottom:6px">Review before finalising · {{ $warnings->count() }} {{ \Illuminate\Support\Str::plural('payslip', $warnings->count()) }} with warnings</div>
            <ul style="margin:0;padding-left:18px;font-size:13px;line-height:1.7">
                @foreach ($warnings as $w)
                    <li><b>{{ $w['name'] }}</b>: {{ implode(' ', $w['items']) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{ $this->table }}
</div>
</x-filament-panels::page>
