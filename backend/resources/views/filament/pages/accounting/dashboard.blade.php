<x-filament-panels::page>
@php
    $fmt = fn ($v) => ((float) $v < 0 ? '-R ' : 'R ').number_format(abs((float) $v), 2, '.', ' ');
    $card = 'border:1px solid rgba(127,127,127,.25);border-radius:12px;padding:16px;overflow-x:auto';
    $muted = 'font-size:12px;color:#6b7280';
    $big = 'font-size:22px;font-weight:700;font-variant-numeric:tabular-nums;margin-top:2px';
    $td = 'padding:6px 8px;border-bottom:1px solid rgba(127,127,127,.12);font-size:13px';
    $tdr = $td.';text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap';
    $max = max(1, collect($months)->flatMap(fn ($m) => [$m['income'], $m['expenses']])->max());
    $tiles = [
        ['Cash in the bank', $cash, null, null],
        ['Customers owe us', $receivable, $receivableOverdue > 0 ? $fmt($receivableOverdue).' overdue' : null, $urls['invoices']],
        ['We owe suppliers', $payable, $payableOverdue > 0 ? $fmt($payableOverdue).' overdue' : null, $urls['bills']],
        ['Owed to providers', $providersOwed, $payoutsInTransit > 0 ? $fmt($payoutsInTransit).' in payout batches' : 'marketplace balances', null],
        ['Profit this month', $mtd['net_profit'], 'income '.$fmt($mtd['income']['total']), null],
        ['Profit this financial year', $ytd['net_profit'], 'since '.\Carbon\Carbon::parse($yearStart)->format('j M Y'), $urls['reports']],
    ];
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    @if ($unmatched > 0 || $pending > 0 || $settings->platform_last_error)
        <div style="border:1px solid #F2C200;background:rgba(242,194,0,.08);border-radius:12px;padding:12px 14px;font-size:13px;display:flex;flex-wrap:wrap;gap:18px">
            @if ($unmatched > 0)<a href="{{ $urls['banking'] }}" style="text-decoration:underline"><b>{{ $unmatched }}</b> bank statement line(s) to match</a>@endif
            @if ($pending > 0)<span><b>{{ $pending }}</b> marketplace line(s) waiting to post (runs every few minutes)</span>@endif
            @if ($settings->platform_last_error)<span style="color:#C8102E">Posting problem: {{ $settings->platform_last_error }}</span>@endif
        </div>
    @endif

    <div style="display:flex;flex-wrap:wrap;gap:8px">
        @foreach ($workLinks as $l)
            <a href="{{ $l['url'] }}" style="display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:999px;border:1px solid rgba(127,127,127,.25);font-size:13px;font-weight:600">
                <x-filament::icon :icon="$l['icon']" style="width:16px;height:16px;color:#D0211C" />{{ $l['label'] }}</a>
        @endforeach
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px">
        @foreach ($tiles as [$label, $value, $sub, $url])
            <div style="{{ $card }}">
                <div style="{{ $muted }}">{{ $label }}</div>
                <div style="{{ $big }};{{ (float) $value < 0 ? 'color:#C8102E' : '' }}">{{ $fmt($value) }}</div>
                @if ($sub)<div style="{{ $muted }};margin-top:2px">{{ $sub }}</div>@endif
                @if ($url)<a href="{{ $url }}" style="font-size:12px;color:#D0211C">Open →</a>@endif
            </div>
        @endforeach
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px">
        <div style="{{ $card }}">
            <div style="font-weight:700;margin-bottom:10px">Income vs expenses — last 12 months</div>
            <div style="display:flex;align-items:flex-end;gap:6px;height:170px">
                @foreach ($months as $m)
                    <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:4px;min-width:0">
                        <div style="display:flex;align-items:flex-end;gap:2px;height:140px;width:100%;justify-content:center">
                            <div title="Income {{ $fmt($m['income']) }}" style="width:42%;background:#1F7A4C;border-radius:3px 3px 0 0;height:{{ max(1, round($m['income'] / $max * 140)) }}px"></div>
                            <div title="Expenses {{ $fmt($m['expenses']) }}" style="width:42%;background:#D0211C;border-radius:3px 3px 0 0;height:{{ max(1, round($m['expenses'] / $max * 140)) }}px"></div>
                        </div>
                        <div style="font-size:10px;color:#6b7280;white-space:nowrap">{{ $m['label'] }}</div>
                    </div>
                @endforeach
            </div>
            <div style="{{ $muted }};margin-top:8px"><span style="display:inline-block;width:10px;height:10px;background:#1F7A4C;border-radius:2px"></span> Income &nbsp; <span style="display:inline-block;width:10px;height:10px;background:#D0211C;border-radius:2px"></span> Expenses</div>
        </div>

        <div style="{{ $card }}">
            <div style="font-weight:700;margin-bottom:8px">Bank, cash &amp; gateway</div>
            <table style="width:100%;border-collapse:collapse">
                @foreach ($banks as $b)
                    <tr><td style="{{ $td }}">{{ $b['name'] }}@if ($b['gateway'])<div style="{{ $muted }}">patient payments not yet settled to the bank</div>@endif</td><td style="{{ $tdr }}">{{ $fmt($b['balance']) }}</td></tr>
                @endforeach
            </table>
            @if ($vat)
                <div style="font-weight:700;margin:14px 0 6px">VAT this period (since {{ \Carbon\Carbon::parse($vat['from'])->format('j M') }})</div>
                <table style="width:100%;border-collapse:collapse">
                    <tr><td style="{{ $td }}">Output VAT</td><td style="{{ $tdr }}">{{ $fmt($vat['output_vat']) }}</td></tr>
                    <tr><td style="{{ $td }}">Input VAT</td><td style="{{ $tdr }}">{{ $fmt($vat['input_vat']) }}</td></tr>
                    <tr><td style="{{ $td }};font-weight:700">{{ $vat['net_vat'] >= 0 ? 'Payable to SARS' : 'Refund due' }}</td><td style="{{ $tdr }};font-weight:700">{{ $fmt(abs($vat['net_vat'])) }}</td></tr>
                </table>
            @else
                <div style="{{ $muted }};margin-top:12px">Not VAT registered — switch VAT on in Accounting settings when Prompt Aid registers.</div>
            @endif
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px">
        <div style="{{ $card }}">
            <div style="font-weight:700;margin-bottom:8px">Where income comes from (this financial year)</div>
            <table style="width:100%;border-collapse:collapse">
                @forelse ($incomeMix as $r)
                    <tr><td style="{{ $td }}">{{ $r['name'] }}</td><td style="{{ $tdr }}">{{ $fmt($r['amount']) }}</td></tr>
                @empty
                    <tr><td style="{{ $td }};color:#6b7280">No income posted yet.</td></tr>
                @endforelse
            </table>
        </div>
        <div style="{{ $card }}">
            <div style="font-weight:700;margin-bottom:8px">Biggest expenses (this financial year)</div>
            <table style="width:100%;border-collapse:collapse">
                @forelse ($topExpenses as $r)
                    <tr><td style="{{ $td }}">{{ $r['name'] }}</td><td style="{{ $tdr }}">{{ $fmt($r['amount']) }}</td></tr>
                @empty
                    <tr><td style="{{ $td }};color:#6b7280">No expenses posted yet.</td></tr>
                @endforelse
            </table>
        </div>
    </div>

    <div style="{{ $card }}">
        <div style="font-weight:700;margin-bottom:10px">Reports</div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px">
            @foreach ($reportLinks as $l)
                <a href="{{ $l['url'] }}" style="display:flex;align-items:center;gap:8px;padding:10px 12px;border-radius:10px;background:rgba(127,127,127,.06);font-size:13px;font-weight:600">
                    <x-filament::icon :icon="$l['icon']" style="width:18px;height:18px;color:#D0211C" />{{ $l['label'] }}</a>
            @endforeach
        </div>
        <div style="{{ $muted }};margin-top:8px">All reports (including sales by customer, budgets, cost centres and the asset register) are under <b>Accounting reports</b> in the menu.</div>
    </div>

    <div style="{{ $muted }}">
        Marketplace posting {{ $settings->platform_posting_enabled ? 'on' : 'off' }}
        @if ($settings->platform_posting_from) · from {{ $settings->platform_posting_from->format('j M Y') }} @endif
        · last run {{ $settings->platform_last_run_at?->diffForHumans() ?? 'never' }}
        @if ($settings->lock_date) · books locked up to {{ $settings->lock_date->format('j M Y') }} @endif
        @if ($urls['settings']) · <a href="{{ $urls['settings'] }}" style="color:#D0211C">Settings</a>@endif
    </div>
</div>
</x-filament-panels::page>
