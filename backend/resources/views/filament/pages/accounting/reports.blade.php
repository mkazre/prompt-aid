<x-filament-panels::page>
@php
    $fmt = fn ($v) => ((float) $v < 0 ? '(R '.number_format(abs((float) $v), 2, '.', ' ').')' : 'R '.number_format((float) $v, 2, '.', ' '));
    $fmtz = fn ($v) => abs((float) $v) < 0.005 ? '—' : $fmt($v);
    $card = 'border:1px solid rgba(127,127,127,.25);border-radius:12px;padding:16px;overflow-x:auto';
    $th = 'text-align:left;padding:7px 8px;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;border-bottom:1px solid rgba(127,127,127,.25)';
    $thr = $th.';text-align:right';
    $td = 'padding:6px 8px;border-bottom:1px solid rgba(127,127,127,.12);font-size:13px';
    $tdr = $td.';text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap';
    $tot = 'font-weight:700;border-top:2px solid rgba(127,127,127,.35)';
    $input = 'padding:6px 8px;border-radius:8px;border:1px solid rgba(127,127,127,.4);background:transparent';
    $sec = function (string $title, array $s) use ($td, $tdr, $fmt, $tot) {
        $h = '<tr><td colspan="3" style="'.$td.';font-weight:700;padding-top:14px">'.e($title).'</td></tr>';
        foreach ($s['rows'] ?? [] as $r) {
            $h .= '<tr><td style="'.$td.';width:90px;color:#6b7280">'.e($r['code'] ?? '').'</td><td style="'.$td.'">'.e($r['name'] ?? '').'</td><td style="'.$tdr.'">'.e($fmt($r['amount'] ?? 0)).'</td></tr>';
        }
        $h .= '<tr><td></td><td style="'.$td.';'.$tot.'">Total '.e(strtolower($title)).'</td><td style="'.$tdr.';'.$tot.'">'.e($fmt($s['total'] ?? 0)).'</td></tr>';

        return $h;
    };
    $line = fn (string $label, $v, bool $strong = false) => '<tr><td></td><td style="'.$td.';'.($strong ? $tot.';font-size:15px' : 'font-weight:700').'">'.e($label).'</td><td style="'.$tdr.';'.($strong ? $tot.';font-size:15px' : 'font-weight:700').'">'.e($fmt($v)).'</td></tr>';
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:end">
        <label style="font-size:13px">Report<br>
            <select wire:model.live="report" style="{{ $input }};min-width:260px">
                @foreach ($reports as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
        </label>
        @if ($report === 'ledger')
            <label style="font-size:13px">Account<br>
                <select wire:model.live="account" style="{{ $input }};min-width:260px">
                    <option value="">Choose an account…</option>
                    @foreach ($accounts as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
                </select>
            </label>
        @endif
        @if ($needsFrom)
            <label style="font-size:13px">From<br><input type="date" wire:model.live.debounce.600ms="from" style="{{ $input }}"></label>
        @endif
        <label style="font-size:13px">{{ $needsFrom ? 'To' : 'As at' }}<br><input type="date" wire:model.live.debounce.600ms="to" style="{{ $input }}"></label>
        @if ($report === 'pl')
            <label style="font-size:13px;display:flex;gap:6px;align-items:center;padding-bottom:8px"><input type="checkbox" wire:model.live="compare"> Compare with the previous period</label>
        @endif
        <x-filament::button wire:click="downloadCsv" icon="heroicon-o-arrow-down-tray" color="gray" size="sm">CSV</x-filament::button>
        <x-filament::button tag="a" href="javascript:window.print()" icon="heroicon-o-printer" color="gray" size="sm">Print</x-filament::button>
    </div>

    <div style="{{ $card }}" wire:loading.class="opacity-50">
        <div style="font-weight:700;font-size:16px">Prompt Aid — {{ $reports[$report] }}</div>
        <div style="font-size:12px;color:#6b7280;margin-bottom:10px">
            {{ $needsFrom ? $fromLabel.' to '.$toLabel : 'As at '.$toLabel }}
        </div>

        @switch($report)
            @case('pl')
                <table style="width:100%;border-collapse:collapse">
                    {!! $sec('Income', $data['income']) !!}
                    {!! $sec('Cost of sales', $data['cost_of_sales']) !!}
                    {!! $line('Gross profit', $data['gross_profit']) !!}
                    {!! $sec('Operating expenses', $data['operating_expenses']) !!}
                    {!! $line('Operating profit', $data['operating_profit']) !!}
                    {!! $sec('Other income', $data['other_income']) !!}
                    {!! $sec('Other expenses', $data['other_expenses']) !!}
                    {!! $line('Net profit', $data['net_profit'], true) !!}
                </table>
                @if (! empty($data['previous']))
                    <div style="margin-top:14px;font-size:13px;color:#6b7280">
                        Previous period ({{ \Carbon\Carbon::parse($data['previous']['from'])->format('j M Y') }} – {{ \Carbon\Carbon::parse($data['previous']['to'])->format('j M Y') }}):
                        income <b>{{ $fmt($data['previous']['income']['total']) }}</b>, gross profit <b>{{ $fmt($data['previous']['gross_profit']) }}</b>, net profit <b>{{ $fmt($data['previous']['net_profit']) }}</b>
                        @php $pp = $data['previous']['net_profit']; @endphp
                        @if (abs($pp) > 0.005) — change <b>{{ round(($data['net_profit'] - $pp) / abs($pp) * 100) }}%</b>@endif
                    </div>
                @endif
                @break

            @case('bs')
                <table style="width:100%;border-collapse:collapse">
                    @foreach ($data['assets'] as $g) {!! $sec($g['label'], $g) !!} @endforeach
                    {!! $line('Total assets', $data['total_assets'], true) !!}
                    @foreach ($data['liabilities'] as $g) {!! $sec($g['label'], $g) !!} @endforeach
                    {!! $sec('Equity', $data['equity']) !!}
                    {!! $line('Total liabilities & equity', $data['total_liabilities_and_equity'], true) !!}
                </table>
                <div style="margin-top:10px;font-size:13px;font-weight:700;color:{{ $data['balanced'] ? '#1F7A4C' : '#C8102E' }}">{{ $data['balanced'] ? 'Balanced' : 'Does not balance — check opening balances and the suspense account' }}</div>
                @break

            @case('tb')
                <table style="width:100%;border-collapse:collapse">
                    <thead><tr><th style="{{ $th }}">Code</th><th style="{{ $th }}">Account</th><th style="{{ $thr }}">Debit</th><th style="{{ $thr }}">Credit</th></tr></thead>
                    <tbody>
                    @foreach ($data['rows'] as $r)
                        <tr><td style="{{ $td }}">{{ $r['code'] }}</td><td style="{{ $td }}"><a href="{{ \App\Filament\Pages\Accounting\AccountingReports::getUrl(['report' => 'ledger', 'account' => $r['account_id']]) }}" style="text-decoration:underline dotted">{{ $r['name'] }}</a></td><td style="{{ $tdr }}">{{ $fmtz($r['debit']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['credit']) }}</td></tr>
                    @endforeach
                    <tr><td></td><td style="{{ $td }};{{ $tot }}">Total</td><td style="{{ $tdr }};{{ $tot }}">{{ $fmt($data['total_debit']) }}</td><td style="{{ $tdr }};{{ $tot }}">{{ $fmt($data['total_credit']) }}</td></tr>
                    </tbody>
                </table>
                @break

            @case('cf')
                <table style="width:100%;border-collapse:collapse">
                    {!! $line('Net profit', $data['net_profit']) !!}
                    {!! $sec('Operating activities (incl. working capital)', $data['operating']) !!}
                    {!! $sec('Investing activities', $data['investing']) !!}
                    {!! $sec('Financing activities', $data['financing']) !!}
                    {!! $line('Opening cash', $data['opening_cash']) !!}
                    {!! $line('Net change in cash', $data['net_change']) !!}
                    {!! $line('Closing cash', $data['closing_cash'], true) !!}
                </table>
                @break

            @case('ledger')
                @if (! $data)
                    <p style="color:#6b7280">Choose an account.</p>
                @else
                    <div style="font-weight:700;margin-bottom:6px">{{ $data['account']['code'] }} · {{ $data['account']['name'] }}</div>
                    <table style="width:100%;border-collapse:collapse">
                        <thead><tr><th style="{{ $th }}">Date</th><th style="{{ $th }}">Journal</th><th style="{{ $th }}">Source</th><th style="{{ $th }}">Description</th><th style="{{ $th }}">Contact</th><th style="{{ $thr }}">Debit</th><th style="{{ $thr }}">Credit</th><th style="{{ $thr }}">Balance</th></tr></thead>
                        <tbody>
                        <tr><td style="{{ $td }}" colspan="7"><i>Opening balance</i></td><td style="{{ $tdr }}">{{ $fmt($data['opening_balance']) }}</td></tr>
                        @forelse ($data['lines'] as $l)
                            <tr>
                                <td style="{{ $td }};white-space:nowrap">{{ \Carbon\Carbon::parse($l['date'])->format('d M Y') }}</td>
                                <td style="{{ $td }}">{{ $l['number'] }}</td>
                                <td style="{{ $td }}">{{ $l['source'] }}</td>
                                <td style="{{ $td }}">{{ $l['description'] }}@if ($l['reference'])<div style="font-size:11px;color:#6b7280">{{ $l['reference'] }}</div>@endif</td>
                                <td style="{{ $td }}">{{ $l['contact'] }}</td>
                                <td style="{{ $tdr }}">{{ $fmtz($l['debit']) }}</td>
                                <td style="{{ $tdr }}">{{ $fmtz($l['credit']) }}</td>
                                <td style="{{ $tdr }}">{{ $fmt($l['balance']) }}</td>
                            </tr>
                        @empty
                            <tr><td style="{{ $td }};color:#6b7280" colspan="8">No postings in this period.</td></tr>
                        @endforelse
                        <tr><td style="{{ $td }};{{ $tot }}" colspan="7">Closing balance</td><td style="{{ $tdr }};{{ $tot }}">{{ $fmt($data['closing_balance']) }}</td></tr>
                        </tbody>
                    </table>
                @endif
                @break

            @case('ar')
            @case('ap')
                <table style="width:100%;border-collapse:collapse">
                    <thead><tr><th style="{{ $th }}">{{ $report === 'ar' ? 'Customer' : 'Supplier' }}</th><th style="{{ $thr }}">Current</th><th style="{{ $thr }}">1–30 days</th><th style="{{ $thr }}">31–60</th><th style="{{ $thr }}">61–90</th><th style="{{ $thr }}">90+</th><th style="{{ $thr }}">Total</th></tr></thead>
                    <tbody>
                    @forelse ($data['rows'] as $r)
                        <tr><td style="{{ $td }}">{{ $r['contact'] }}</td><td style="{{ $tdr }}">{{ $fmtz($r['current']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['d30']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['d60']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['d90']) }}</td><td style="{{ $tdr }};color:{{ $r['d90plus'] > 0 ? '#C8102E' : 'inherit' }}">{{ $fmtz($r['d90plus']) }}</td><td style="{{ $tdr }};font-weight:700">{{ $fmt($r['total']) }}</td></tr>
                    @empty
                        <tr><td style="{{ $td }};color:#6b7280" colspan="7">Nothing outstanding.</td></tr>
                    @endforelse
                    @php $t = $data['totals']; @endphp
                    <tr><td style="{{ $td }};{{ $tot }}">Total</td><td style="{{ $tdr }};{{ $tot }}">{{ $fmt($t['current']) }}</td><td style="{{ $tdr }};{{ $tot }}">{{ $fmt($t['d30']) }}</td><td style="{{ $tdr }};{{ $tot }}">{{ $fmt($t['d60']) }}</td><td style="{{ $tdr }};{{ $tot }}">{{ $fmt($t['d90']) }}</td><td style="{{ $tdr }};{{ $tot }}">{{ $fmt($t['d90plus']) }}</td><td style="{{ $tdr }};{{ $tot }}">{{ $fmt($t['total']) }}</td></tr>
                    </tbody>
                </table>
                <div style="font-size:12px;color:#6b7280;margin-top:8px">Invoices and bills only. What the marketplace owes providers is the "Provider Balances Payable" account (see Finance → Finance overview for each provider).</div>
                @break

            @case('vat')
                <table style="width:100%;border-collapse:collapse;max-width:640px">
                    <tr><td style="{{ $td }};font-weight:700" colspan="2">Supplies (sales)</td></tr>
                    <tr><td style="{{ $td }}">Standard-rated supplies (excl. VAT)</td><td style="{{ $tdr }}">{{ $fmt($data['supplies']['standard_excl']) }}</td></tr>
                    <tr><td style="{{ $td }}">Standard-rated supplies (incl. VAT) — field 1</td><td style="{{ $tdr }}">{{ $fmt($data['supplies']['standard_incl']) }}</td></tr>
                    <tr><td style="{{ $td }}">Zero-rated supplies — field 2</td><td style="{{ $tdr }}">{{ $fmt($data['supplies']['zero_rated']) }}</td></tr>
                    <tr><td style="{{ $td }}">Exempt supplies — field 3</td><td style="{{ $tdr }}">{{ $fmt($data['supplies']['exempt']) }}</td></tr>
                    <tr><td style="{{ $td }};font-weight:700">Output VAT</td><td style="{{ $tdr }};font-weight:700">{{ $fmt($data['output_vat']) }}</td></tr>
                    <tr><td style="{{ $td }};font-weight:700;padding-top:14px" colspan="2">Purchases</td></tr>
                    <tr><td style="{{ $td }}">Standard-rated purchases (excl. VAT)</td><td style="{{ $tdr }}">{{ $fmt($data['purchases']['standard_excl']) }}</td></tr>
                    <tr><td style="{{ $td }};font-weight:700">Input VAT</td><td style="{{ $tdr }};font-weight:700">{{ $fmt($data['input_vat']) }}</td></tr>
                    <tr><td style="{{ $td }};{{ $tot }}">{{ $data['net_vat'] >= 0 ? 'VAT payable to SARS' : 'VAT refund due' }}</td><td style="{{ $tdr }};{{ $tot }}">{{ $fmt(abs($data['net_vat'])) }}</td></tr>
                </table>
                <div style="font-size:12px;color:#6b7280;margin-top:8px">Verify against SARS eFiling before submitting.</div>
                @break

            @case('budget')
                <table style="width:100%;border-collapse:collapse">
                    <thead><tr><th style="{{ $th }}">Account</th><th style="{{ $thr }}">Budget to date</th><th style="{{ $thr }}">Actual</th><th style="{{ $thr }}">Variance</th><th style="{{ $thr }}">%</th><th style="{{ $thr }}">Full-year budget</th></tr></thead>
                    <tbody>
                    @forelse ($data['rows'] as $r)
                        @php $bad = $r['type'] === 'expense' ? $r['variance'] > 0 : $r['variance'] < 0; @endphp
                        <tr><td style="{{ $td }}">{{ $r['code'] }} · {{ $r['name'] }}</td><td style="{{ $tdr }}">{{ $fmt($r['budget']) }}</td><td style="{{ $tdr }}">{{ $fmt($r['actual']) }}</td><td style="{{ $tdr }};color:{{ $bad ? '#C8102E' : '#1F7A4C' }}">{{ $fmt($r['variance']) }}</td><td style="{{ $tdr }}">{{ $r['percent'] !== null ? $r['percent'].'%' : '—' }}</td><td style="{{ $tdr }}">{{ $fmt($r['full_year_budget']) }}</td></tr>
                    @empty
                        <tr><td style="{{ $td }};color:#6b7280" colspan="6">No budgets for this financial year yet — set them under Accounting → Budgets.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                @break
        @endswitch
    </div>
</div>
</x-filament-panels::page>
