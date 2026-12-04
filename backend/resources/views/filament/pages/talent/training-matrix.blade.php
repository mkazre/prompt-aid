<x-filament-panels::page>
@php
    extract(\App\Filament\Pages\Payroll\PayrollPage::styles());
    // Status: icon + label + colour (never colour alone).
    $st = ['ok' => ['✓', 'Done', '#1F7A4C', 'rgba(31,122,76,.10)'], 'expiring' => ['!', 'Expiring', '#8a5a00', 'rgba(242,194,0,.18)'],
        'expired' => ['✕', 'Expired', '#C8102E', 'rgba(200,16,46,.10)'], 'missing' => ['✕', 'Missing', '#C8102E', 'rgba(200,16,46,.10)'],
        'booked' => ['◷', 'Booked', '#1F4E7A', 'rgba(31,78,122,.10)']];
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px">
        <div style="{{ $card }}"><div style="{{ $lab }}">Compliance</div><div style="{{ $val }}">{{ rtrim(rtrim(number_format($mx['compliance'], 1), '0'), '.') }}%</div></div>
        @foreach ($mx['totals'] as $k => $n)
            <div style="{{ $card }}"><div style="{{ $lab }}">{{ $st[$k][0] }} {{ $st[$k][1] }}</div><div style="{{ $val }}">{{ $n }}</div></div>
        @endforeach
    </div>
    <div style="{{ $panel }}">
        @if ($mx['courses']->isEmpty())
            <div style="color:#6b7280">No mandatory courses. Mark courses as mandatory in Payroll setup → Training courses.</div>
        @else
            <table style="width:100%;border-collapse:collapse">
                <thead><tr><th style="{{ $th }}">Employee</th>
                    @foreach ($mx['courses'] as $c)<th style="{{ $th }};white-space:normal;min-width:110px">{{ $c->name }}@if ($c->department)<br><span style="text-transform:none;font-weight:400">{{ $c->department->name }} only</span>@endif</th>@endforeach
                </tr></thead>
                <tbody>
                @foreach ($mx['rows'] as $row)
                    <tr><td style="{{ $td }};font-weight:700">{{ $row['employee']->name }}<div style="font-weight:400;font-size:12px;color:#6b7280">{{ $row['employee']->department?->name }}</div></td>
                        @foreach ($row['cells'] as $cell)
                            @if ($cell === null)
                                <td style="{{ $td }};color:#9ca3af">n/a</td>
                            @else
                                @php [$icon, $label, $fg, $bg] = $st[$cell['status']]; $exp = $cell['record']?->expires_on; @endphp
                                <td style="{{ $td }}"><span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:700;color:{{ $fg }};background:{{ $bg }}">{{ $icon }} {{ $label }}</span>
                                    @if ($exp)<div style="font-size:11px;color:#6b7280">until {{ $exp->format('j M Y') }}</div>@endif</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
        <div style="font-size:12px;color:#6b7280;margin-top:10px">“Expiring” = certificate ends in the next 60 days. Book renewals in People & talent → Training.</div>
    </div>
</div>
</x-filament-panels::page>
