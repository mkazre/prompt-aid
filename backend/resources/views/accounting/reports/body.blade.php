{{-- Report body shared by the Staff report screens and the print / PDF view. Expects $report, $data, $ledgerUrl (closure|null). --}}
@php
    $fmt = fn ($v) => ((float) $v < 0 ? '(R '.number_format(abs((float) $v), 2, '.', ' ').')' : 'R '.number_format((float) $v, 2, '.', ' '));
    $fmtz = fn ($v) => abs((float) $v) < 0.005 ? '—' : $fmt($v);
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%';
    $th = 'text-align:left;padding:8px 10px;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;border-bottom:1px solid rgba(127,127,127,.25);white-space:nowrap';
    $thr = $th.';text-align:right';
    $td = 'padding:7px 10px;border-bottom:1px solid rgba(127,127,127,.12);font-size:13px;vertical-align:top';
    $tdr = $td.';text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap';
    $tot = 'font-weight:700;border-top:2px solid rgba(127,127,127,.35)';
    $grand = 'font-weight:800;border-top:2px solid rgba(127,127,127,.5);border-bottom:3px double rgba(127,127,127,.5);font-size:14px';
    $secHead = 'padding:14px 10px 6px;font-weight:800;font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:#D0211C';
    $muted = 'color:#6b7280';
    $link = function ($id, $label) use ($ledgerUrl) {
        return $ledgerUrl && $id ? '<a href="'.e($ledgerUrl($id)).'" style="color:inherit;text-decoration:underline dotted;text-underline-offset:3px">'.e($label).'</a>' : e($label);
    };
    $sec = function (string $title, array $s) use ($td, $tdr, $fmt, $tot, $secHead, $link, $muted) {
        $h = '<tr><td colspan="3" style="'.$secHead.'">'.e($title).'</td></tr>';
        foreach ($s['rows'] ?? [] as $r) {
            $h .= '<tr><td style="'.$td.';width:80px;'.$muted.'">'.e($r['code'] ?? '').'</td><td style="'.$td.'">'.$link($r['account_id'] ?? null, $r['name'] ?? '').'</td><td style="'.$tdr.'">'.e($fmt($r['amount'] ?? 0)).'</td></tr>';
        }
        $h .= '<tr><td></td><td style="'.$td.';'.$tot.'">Total '.e(strtolower($title)).'</td><td style="'.$tdr.';'.$tot.'">'.e($fmt($s['total'] ?? 0)).'</td></tr>';

        return $h;
    };
    $line = fn (string $label, $v, bool $strong = false) => '<tr><td></td><td style="'.$td.';'.($strong ? $grand : 'font-weight:700').'">'.e($label).'</td><td style="'.$tdr.';'.($strong ? $grand : 'font-weight:700').'">'.e($fmt($v)).'</td></tr>';
    $empty = fn (int $cols, string $msg) => '<tr><td colspan="'.$cols.'" style="'.$td.';'.$muted.';padding:22px 10px;text-align:center">'.e($msg).'</td></tr>';
@endphp

@switch($report)
    @case('exec')
        @php $c = $data['columns']; $pos = $data['position']; @endphp
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin-bottom:18px">
            @foreach ([['Cash & bank', $pos['cash']], ['Debtors (owed to us)', $pos['receivables']], ['Creditors (we owe)', $pos['payables']], ['Net assets', $pos['net_assets']]] as [$l, $v])
                <div style="border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:12px 14px">
                    <div style="font-size:11px;text-transform:uppercase;letter-spacing:.05em;{{ $muted }}">{{ $l }}</div>
                    <div style="font-size:20px;font-weight:800;margin-top:4px;font-variant-numeric:tabular-nums">{{ $fmt($v) }}</div>
                </div>
            @endforeach
        </div>
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Performance</th>@foreach ($data['labels'] as $l)<th style="{{ $thr }}">{{ $l }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach (['income' => 'Income', 'cost_of_sales' => 'Cost of sales', 'gross_profit' => 'Gross profit', 'expenses' => 'Operating expenses', 'net_profit' => 'Net profit'] as $k => $label)
                <tr><td style="{{ $td }};{{ in_array($k, ['gross_profit', 'net_profit']) ? 'font-weight:700' : '' }}">{{ $label }}</td>@foreach ($c as $col)<td style="{{ $tdr }};{{ in_array($k, ['gross_profit', 'net_profit']) ? 'font-weight:700' : '' }}">{{ $fmt($col[$k]) }}</td>@endforeach</tr>
            @endforeach
            <tr><td style="{{ $td }}">Gross margin</td>@foreach ($c as $col)<td style="{{ $tdr }}">{{ $pct($col['gross_margin']) }}</td>@endforeach</tr>
            <tr><td style="{{ $td }}">Net margin</td>@foreach ($c as $col)<td style="{{ $tdr }}">{{ $pct($col['net_margin']) }}</td>@endforeach</tr>
            </tbody>
        </table>
        <table style="width:100%;border-collapse:collapse;margin-top:18px;max-width:560px">
            <thead><tr><th style="{{ $th }}">Position &amp; ratios</th><th style="{{ $thr }}">As at {{ \Carbon\Carbon::parse($data['as_at'])->format('j M Y') }}</th></tr></thead>
            <tr><td style="{{ $td }}">Current assets</td><td style="{{ $tdr }}">{{ $fmt($pos['current_assets']) }}</td></tr>
            <tr><td style="{{ $td }}">Current liabilities</td><td style="{{ $tdr }}">{{ $fmt($pos['current_liabilities']) }}</td></tr>
            <tr><td style="{{ $td }}">Current ratio <span style="{{ $muted }};font-size:11px">(above 1 = can cover short-term debts)</span></td><td style="{{ $tdr }}">{{ $pos['current_ratio'] ?? '—' }}</td></tr>
            <tr><td style="{{ $td }}">Debtor days <span style="{{ $muted }};font-size:11px">(how long customers take to pay)</span></td><td style="{{ $tdr }}">{{ $pos['debtor_days'] ?? '—' }}</td></tr>
            <tr><td style="{{ $td }}">Creditor days <span style="{{ $muted }};font-size:11px">(how long we take to pay)</span></td><td style="{{ $tdr }}">{{ $pos['creditor_days'] ?? '—' }}</td></tr>
        </table>
        @break

    @case('pl')
    @case('costcentre')
        @php
            $cols = $data['columns'];
            $n = count($cols);
            $variance = $report === 'pl' && $n === 2 && ! str_starts_with((string) end($cols)['label'], 'Total');
            $vcell = function ($a, $b) use ($tdr, $fmt) {
                $d = round($a - $b, 2);
                $p = abs($b) > 0.005 ? round($d / abs($b) * 100) : null;

                return '<td style="'.$tdr.';color:'.($d >= 0 ? '#1F7A4C' : '#C8102E').'">'.e($fmt($d)).'</td><td style="'.$tdr.';color:#6b7280">'.($p === null ? '—' : e(($p > 0 ? '+' : '').$p.'%')).'</td>';
            };
            $span = $n + 2 + ($variance ? 2 : 0);
        @endphp
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Code</th><th style="{{ $th }}">Account</th>
                @foreach ($cols as $c)<th style="{{ $thr }}">{{ $c['label'] }}</th>@endforeach
                @if ($variance)<th style="{{ $thr }}">Change</th><th style="{{ $thr }}">%</th>@endif
            </tr></thead>
            <tbody>
            @php $totalRow = function (string $label, array $vals, bool $strong = false) use ($td, $tdr, $tot, $grand, $fmt, $variance, $vcell) {
                $st = $strong ? $grand : $tot;
                $h = '<tr><td></td><td style="'.$td.';'.$st.'">'.e($label).'</td>';
                foreach ($vals as $v) { $h .= '<td style="'.$tdr.';'.$st.'">'.e($fmt($v)).'</td>'; }
                if ($variance) { $h .= $vcell($vals[0], $vals[1]); }

                return $h.'</tr>';
            }; @endphp
            @foreach (['income', 'cost_of_sales'] as $k)
                @include('accounting.reports.pl-section', ['s' => $data['sections'][$k]])
            @endforeach
            {!! $totalRow('Gross profit', $data['gross_profit']) !!}
            @include('accounting.reports.pl-section', ['s' => $data['sections']['operating_expenses']])
            {!! $totalRow('Operating profit', $data['operating_profit']) !!}
            @foreach (['other_income', 'other_expenses'] as $k)
                @if ($data['sections'][$k]['rows'])
                    @include('accounting.reports.pl-section', ['s' => $data['sections'][$k]])
                @endif
            @endforeach
            {!! $totalRow('Net profit / (loss)', $data['net_profit'], true) !!}
            <tr><td></td><td style="{{ $td }};{{ $muted }}">Gross margin</td>@foreach ($data['gross_margin'] as $g)<td style="{{ $tdr }};{{ $muted }}">{{ $pct($g) }}</td>@endforeach @if ($variance)<td colspan="2"></td>@endif</tr>
            </tbody>
        </table>
        @if ($report === 'costcentre' && $n <= 2)
            <p style="{{ $muted }};font-size:13px;margin-top:10px">No cost centres yet. Add them under Accounting setup → Cost centres and choose one on invoice, bill and journal lines.</p>
        @endif
        @break

    @case('bs')
        @php $dates = $data['dates']; $n = count($dates); @endphp
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Code</th><th style="{{ $th }}">Account</th>@foreach ($dates as $d)<th style="{{ $thr }}">{{ \Carbon\Carbon::parse($d)->format('j M Y') }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($data['sections'] as $s)
                @if ($s['kind'] === 'grand')
                    <tr><td></td><td style="{{ $td }};{{ $grand }}">{{ $s['label'] }}</td>@foreach ($s['totals'] as $v)<td style="{{ $tdr }};{{ $grand }}">{{ $fmt($v) }}</td>@endforeach</tr>
                    <tr><td colspan="{{ $n + 2 }}" style="height:10px"></td></tr>
                @else
                    <tr><td colspan="{{ $n + 2 }}" style="{{ $secHead }}">{{ $s['label'] }}</td></tr>
                    @foreach ($s['rows'] as $r)
                        <tr><td style="{{ $td }};width:80px;{{ $muted }}">{{ $r['code'] }}</td><td style="{{ $td }}">{!! $link($r['account_id'], $r['name']) !!}</td>@foreach ($r['amounts'] as $v)<td style="{{ $tdr }}">{{ $fmtz($v) }}</td>@endforeach</tr>
                    @endforeach
                    <tr><td></td><td style="{{ $td }};{{ $tot }}">Total {{ strtolower($s['label']) }}</td>@foreach ($s['totals'] as $v)<td style="{{ $tdr }};{{ $tot }}">{{ $fmt($v) }}</td>@endforeach</tr>
                @endif
            @endforeach
            </tbody>
        </table>
        <div style="margin-top:12px;font-size:13px;font-weight:700;color:{{ $data['balanced'] ? '#1F7A4C' : '#C8102E' }}">{{ $data['balanced'] ? '✓ Balanced: assets = liabilities + equity' : 'Does not balance: check opening balances and the suspense account' }}</div>
        @break

    @case('tb')
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Code</th><th style="{{ $th }}">Account</th><th style="{{ $th }}">Type</th><th style="{{ $thr }}">Debit</th><th style="{{ $thr }}">Credit</th></tr></thead>
            <tbody>
            @forelse ($data['rows'] as $r)
                <tr><td style="{{ $td }};{{ $muted }}">{{ $r['code'] }}</td><td style="{{ $td }}">{!! $link($r['account_id'], $r['name']) !!}</td><td style="{{ $td }};{{ $muted }}">{{ ucfirst($r['type']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['debit']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['credit']) }}</td></tr>
            @empty
                {!! $empty(5, 'Nothing posted yet.') !!}
            @endforelse
            <tr><td></td><td style="{{ $td }};{{ $grand }}" colspan="2">Total</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($data['total_debit']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($data['total_credit']) }}</td></tr>
            </tbody>
        </table>
        <div style="margin-top:10px;font-size:13px;font-weight:700;color:{{ abs($data['total_debit'] - $data['total_credit']) < 0.01 ? '#1F7A4C' : '#C8102E' }}">{{ abs($data['total_debit'] - $data['total_credit']) < 0.01 ? '✓ Debits equal credits' : 'Out of balance' }}</div>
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
            <p style="{{ $muted }};padding:24px 0;text-align:center">Choose an account above.</p>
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
                        <td style="{{ $td }}">{{ $l['description'] }}@if ($l['reference'])<div style="font-size:11px;{{ $muted }}">{{ $l['reference'] }}</div>@endif</td>
                        <td style="{{ $td }}">{{ $l['contact'] }}</td>
                        <td style="{{ $tdr }}">{{ $fmtz($l['debit']) }}</td>
                        <td style="{{ $tdr }}">{{ $fmtz($l['credit']) }}</td>
                        <td style="{{ $tdr }}">{{ $fmt($l['balance']) }}</td>
                    </tr>
                @empty
                    {!! $empty(8, 'No postings in this period.') !!}
                @endforelse
                <tr><td style="{{ $td }};{{ $grand }}" colspan="7">Closing balance</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($data['closing_balance']) }}</td></tr>
                </tbody>
            </table>
        @endif
        @break

    @case('transactions')
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Date</th><th style="{{ $th }}">Journal</th><th style="{{ $th }}">Account</th><th style="{{ $th }}">Description</th><th style="{{ $th }}">Contact</th><th style="{{ $th }}">Cost centre</th><th style="{{ $thr }}">Debit</th><th style="{{ $thr }}">Credit</th></tr></thead>
            <tbody>
            @forelse ($data['lines'] as $l)
                <tr>
                    <td style="{{ $td }};white-space:nowrap">{{ \Carbon\Carbon::parse($l['date'])->format('d M Y') }}</td>
                    <td style="{{ $td }}">{{ $l['number'] }}<div style="font-size:11px;{{ $muted }}">{{ $l['source'] }}</div></td>
                    <td style="{{ $td }}">{{ $l['account'] }}</td>
                    <td style="{{ $td }}">{{ $l['description'] }}@if ($l['reference'])<div style="font-size:11px;{{ $muted }}">{{ $l['reference'] }}</div>@endif</td>
                    <td style="{{ $td }}">{{ $l['contact'] }}</td>
                    <td style="{{ $td }}">{{ $l['cost_centre'] }}</td>
                    <td style="{{ $tdr }}">{{ $fmtz($l['debit']) }}</td>
                    <td style="{{ $tdr }}">{{ $fmtz($l['credit']) }}</td>
                </tr>
            @empty
                {!! $empty(8, 'No transactions match.') !!}
            @endforelse
            <tr><td colspan="6" style="{{ $td }};{{ $grand }}">Total</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($data['total_debit']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($data['total_credit']) }}</td></tr>
            </tbody>
        </table>
        @if ($data['truncated'])<p style="{{ $muted }};font-size:12px">Showing the first 3 000 lines: narrow the dates or filters.</p>@endif
        @break

    @case('daybook')
        @forelse ($data['entries'] as $e)
            <div style="border:1px solid rgba(127,127,127,.18);border-radius:10px;margin-bottom:10px;overflow:hidden;break-inside:avoid">
                <div style="display:flex;flex-wrap:wrap;gap:6px 18px;align-items:baseline;padding:8px 12px;background:rgba(127,127,127,.06)">
                    <b>{{ $e['number'] }}</b>
                    <span>{{ \Carbon\Carbon::parse($e['date'])->format('d M Y') }}</span>
                    <span style="font-size:12px;padding:1px 8px;border-radius:999px;background:rgba(208,33,28,.08);color:#D0211C">{{ $e['source'] }}</span>
                    <span style="flex:1;min-width:200px">{{ $e['memo'] }}@if ($e['reference']) <span style="{{ $muted }}">· {{ $e['reference'] }}</span>@endif</span>
                    @if ($e['by'])<span style="font-size:12px;{{ $muted }}">by {{ $e['by'] }}</span>@endif
                </div>
                <table style="width:100%;border-collapse:collapse">
                    @foreach ($e['lines'] as $l)
                        <tr><td style="{{ $td }}">{{ $l['account'] }}</td><td style="{{ $td }};{{ $muted }}">{{ $l['description'] }}@if ($l['contact']) · {{ $l['contact'] }}@endif</td><td style="{{ $tdr }};width:130px">{{ $fmtz($l['debit']) }}</td><td style="{{ $tdr }};width:130px">{{ $fmtz($l['credit']) }}</td></tr>
                    @endforeach
                </table>
            </div>
        @empty
            <p style="{{ $muted }};padding:24px 0;text-align:center">No journals in this period.</p>
        @endforelse
        <div style="font-weight:700;margin-top:6px">{{ count($data['entries']) }} journals · total value {{ $fmt($data['total']) }}</div>
        @break

    @case('ar')
    @case('ap')
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">{{ $report === 'ar' ? 'Customer' : 'Supplier' }}</th><th style="{{ $thr }}">Current</th><th style="{{ $thr }}">1–30 days</th><th style="{{ $thr }}">31–60</th><th style="{{ $thr }}">61–90</th><th style="{{ $thr }}">90+</th><th style="{{ $thr }}">Total</th></tr></thead>
            <tbody>
            @forelse ($data['rows'] as $r)
                <tr><td style="{{ $td }}">{{ $r['contact'] }}</td><td style="{{ $tdr }}">{{ $fmtz($r['current']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['d30']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['d60']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['d90']) }}</td><td style="{{ $tdr }};color:{{ $r['d90plus'] > 0 ? '#C8102E' : 'inherit' }}">{{ $fmtz($r['d90plus']) }}</td><td style="{{ $tdr }};font-weight:700">{{ $fmt($r['total']) }}</td></tr>
            @empty
                {!! $empty(7, 'Nothing outstanding.') !!}
            @endforelse
            @php $t = $data['totals']; @endphp
            <tr><td style="{{ $td }};{{ $grand }}">Total</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($t['current']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($t['d30']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($t['d60']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($t['d90']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($t['d90plus']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($t['total']) }}</td></tr>
            </tbody>
        </table>
        <div style="font-size:12px;{{ $muted }};margin-top:8px">Invoices and bills (after credit notes and write-offs). What the marketplace owes providers is the "Provider Balances Payable" account.</div>
        @break

    @case('sales')
    @case('purchases')
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">{{ $report === 'sales' ? 'Customer' : 'Supplier' }}</th><th style="{{ $thr }}">{{ $report === 'sales' ? 'Invoices' : 'Bills' }}</th><th style="{{ $thr }}">Gross (excl. VAT)</th><th style="{{ $thr }}">Credit notes</th><th style="{{ $thr }}">Net (excl. VAT)</th><th style="{{ $thr }}">VAT</th><th style="{{ $thr }}">Outstanding</th><th style="{{ $thr }}">Share</th></tr></thead>
            <tbody>
            @forelse ($data['rows'] as $r)
                <tr><td style="{{ $td }}">{{ $r['contact'] }}</td><td style="{{ $tdr }}">{{ $r['count'] }}</td><td style="{{ $tdr }}">{{ $fmt($r['gross']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['credits']) }}</td><td style="{{ $tdr }};font-weight:700">{{ $fmt($r['net']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['vat']) }}</td><td style="{{ $tdr }}">{{ $fmtz($r['outstanding']) }}</td>
                    <td style="{{ $tdr }};min-width:110px"><div style="display:flex;align-items:center;gap:6px;justify-content:flex-end"><div style="width:60px;height:6px;border-radius:3px;background:rgba(127,127,127,.15)"><div style="height:6px;border-radius:3px;background:#D0211C;width:{{ max(0, min(100, (float) $r['share'])) }}%"></div></div>{{ $pct($r['share']) }}</div></td></tr>
            @empty
                {!! $empty(8, 'Nothing in this period.') !!}
            @endforelse
            @php $t = $data['totals']; @endphp
            <tr><td style="{{ $td }};{{ $grand }}">Total</td><td style="{{ $tdr }};{{ $grand }}">{{ $t['count'] }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($t['gross']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($t['credits']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($t['net']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($t['vat']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($t['outstanding']) }}</td><td style="{{ $grand }}"></td></tr>
            </tbody>
        </table>
        @if ($report === 'sales')<div style="font-size:12px;{{ $muted }};margin-top:8px">Invoices raised in the books. Marketplace revenue (commission and fees posted automatically) is in the profit &amp; loss.</div>@endif
        @break

    @case('vat')
        <table style="width:100%;border-collapse:collapse;max-width:680px">
            <tr><td style="{{ $secHead }}" colspan="2">Supplies (sales)</td></tr>
            <tr><td style="{{ $td }}">Standard-rated supplies (excl. VAT)</td><td style="{{ $tdr }}">{{ $fmt($data['supplies']['standard_excl']) }}</td></tr>
            <tr><td style="{{ $td }}">Standard-rated supplies (incl. VAT) — field 1</td><td style="{{ $tdr }}">{{ $fmt($data['supplies']['standard_incl']) }}</td></tr>
            <tr><td style="{{ $td }}">Zero-rated supplies — field 2</td><td style="{{ $tdr }}">{{ $fmt($data['supplies']['zero_rated']) }}</td></tr>
            <tr><td style="{{ $td }}">Exempt supplies — field 3</td><td style="{{ $tdr }}">{{ $fmt($data['supplies']['exempt']) }}</td></tr>
            <tr><td style="{{ $td }};font-weight:700">Output VAT</td><td style="{{ $tdr }};font-weight:700">{{ $fmt($data['output_vat']) }}</td></tr>
            <tr><td style="{{ $secHead }}" colspan="2">Purchases</td></tr>
            <tr><td style="{{ $td }}">Standard-rated purchases (excl. VAT)</td><td style="{{ $tdr }}">{{ $fmt($data['purchases']['standard_excl']) }}</td></tr>
            <tr><td style="{{ $td }};font-weight:700">Input VAT</td><td style="{{ $tdr }};font-weight:700">{{ $fmt($data['input_vat']) }}</td></tr>
            <tr><td style="{{ $td }};{{ $grand }}">{{ $data['net_vat'] >= 0 ? 'VAT payable to SARS' : 'VAT refund due' }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt(abs($data['net_vat'])) }}</td></tr>
        </table>
        <div style="font-size:12px;{{ $muted }};margin-top:8px">Verify against SARS eFiling before submitting. Prompt Aid is not VAT registered unless switched on under Accounting setup → Settings.</div>
        @break

    @case('budget')
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Account</th><th style="{{ $thr }}">Budget to date</th><th style="{{ $thr }}">Actual</th><th style="{{ $thr }}">Variance</th><th style="{{ $thr }}">%</th><th style="{{ $thr }}">Full-year budget</th></tr></thead>
            <tbody>
            @forelse ($data['rows'] as $r)
                @php $bad = $r['type'] === 'expense' ? $r['variance'] > 0 : $r['variance'] < 0; @endphp
                <tr><td style="{{ $td }}">{{ $r['code'] }} · {{ $r['name'] }}</td><td style="{{ $tdr }}">{{ $fmt($r['budget']) }}</td><td style="{{ $tdr }}">{{ $fmt($r['actual']) }}</td><td style="{{ $tdr }};color:{{ $bad ? '#C8102E' : '#1F7A4C' }}">{{ $fmt($r['variance']) }}</td><td style="{{ $tdr }}">{{ $r['percent'] !== null ? $r['percent'].'%' : '—' }}</td><td style="{{ $tdr }}">{{ $fmt($r['full_year_budget']) }}</td></tr>
            @empty
                {!! $empty(6, 'No budgets for this financial year yet: set them under Accounting → Budgets.') !!}
            @endforelse
            </tbody>
        </table>
        @break

    @case('assets')
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">No.</th><th style="{{ $th }}">Asset</th><th style="{{ $th }}">Category</th><th style="{{ $th }}">Purchased</th><th style="{{ $th }}">Method</th><th style="{{ $thr }}">Cost</th><th style="{{ $thr }}">Accum. depreciation</th><th style="{{ $thr }}">Book value</th></tr></thead>
            <tbody>
            @forelse ($data['rows'] as $r)
                <tr><td style="{{ $td }};{{ $muted }}">{{ $r['number'] }}</td><td style="{{ $td }}">{{ $r['name'] }}</td><td style="{{ $td }}">{{ $r['category'] }}</td><td style="{{ $td }};white-space:nowrap">{{ \Carbon\Carbon::parse($r['purchase_date'])->format('d M Y') }}</td><td style="{{ $td }}">{{ $r['method'] }}</td><td style="{{ $tdr }}">{{ $fmt($r['cost']) }}</td><td style="{{ $tdr }}">{{ $fmt($r['accumulated']) }}</td><td style="{{ $tdr }};font-weight:700">{{ $fmt($r['book_value']) }}</td></tr>
            @empty
                {!! $empty(8, 'No fixed assets registered yet.') !!}
            @endforelse
            <tr><td colspan="5" style="{{ $td }};{{ $grand }}">Total</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($data['totals']['cost']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($data['totals']['accumulated']) }}</td><td style="{{ $tdr }};{{ $grand }}">{{ $fmt($data['totals']['book_value']) }}</td></tr>
            </tbody>
        </table>
        @break
@endswitch
