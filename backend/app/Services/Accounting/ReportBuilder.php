<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use Carbon\Carbon;

/**
 * One place that turns report parameters into report data, used by the report screens, the print / PDF view and
 * the CSV export, so all three always agree.
 */
class ReportBuilder
{
    public const REPORTS = [
        'exec' => 'Executive summary',
        'pl' => 'Profit & loss (income statement)',
        'bs' => 'Balance sheet',
        'tb' => 'Trial balance',
        'cf' => 'Cash flow statement',
        'ledger' => 'General ledger',
        'transactions' => 'Account transactions',
        'daybook' => 'Journal report (day book)',
        'ar' => 'Aged receivables (debtors)',
        'ap' => 'Aged payables (creditors)',
        'sales' => 'Sales by customer',
        'purchases' => 'Purchases by supplier',
        'vat' => 'VAT201 report',
        'budget' => 'Budget vs actual',
        'costcentre' => 'Profit & loss by cost centre',
        'assets' => 'Fixed asset register',
    ];

    /** Reports that cover a period (from–to); the rest are "as at" a date. */
    public const PERIOD_REPORTS = ['pl', 'cf', 'ledger', 'transactions', 'daybook', 'sales', 'purchases', 'vat', 'budget', 'costcentre'];

    public const PRESETS = [
        'this_month' => 'This month', 'last_month' => 'Last month', 'this_quarter' => 'This quarter', 'last_quarter' => 'Last quarter',
        'this_year' => 'This financial year', 'last_year' => 'Last financial year', 'custom' => 'Custom dates',
    ];

    public static function presetRange(string $preset): ?array
    {
        $s = AccountingSetting::current();
        $now = now()->startOfDay();
        $fy = Carbon::instance($s->yearStart($now));
        // Quarters follow the financial year (Mar–May, Jun–Aug, …).
        $qStart = $fy->copy()->addMonths(intdiv((int) $fy->diffInMonths($now->copy()->startOfMonth()), 3) * 3);

        return match ($preset) {
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'last_month' => [$now->copy()->startOfMonth()->subMonthNoOverflow(), $now->copy()->startOfMonth()->subDay()],
            'this_quarter' => [$qStart, $qStart->copy()->addMonths(3)->subDay()],
            'last_quarter' => [$qStart->copy()->subMonths(3), $qStart->copy()->subDay()],
            'this_year' => [$fy, $fy->copy()->addYear()->subDay()],
            'last_year' => [$fy->copy()->subYear(), $fy->copy()->subDay()],
            default => null,
        };
    }

    /**
     * @param  array{from:string, to:string, compare?:string, view?:string, account?:?int, contact?:?int, cost_centre?:?string, source?:?string, type?:?string}  $p
     */
    public function build(string $report, array $p): array
    {
        $r = app(Reports::class);
        $from = $p['from'];
        $to = $p['to'];
        $compare = $p['compare'] ?? 'none';
        $cc = isset($p['cost_centre']) && $p['cost_centre'] !== '' && $p['cost_centre'] !== null ? (int) $p['cost_centre'] : null;

        return match ($report) {
            'exec' => $r->executiveSummary($to),
            'pl' => $r->plColumns($this->plColumns($from, $to, $compare, $p['view'] ?? 'single', $cc)),
            'bs' => $r->balanceSheetColumns(match ($compare) {
                'year' => [$to, Carbon::parse($to)->subYear()->toDateString()],
                'previous' => [$to, Carbon::parse($to)->startOfMonth()->subDay()->toDateString()],
                'both' => [$to, Carbon::parse($to)->startOfMonth()->subDay()->toDateString(), Carbon::parse($to)->subYear()->toDateString()],
                default => [$to],
            }),
            'tb' => $r->trialBalance($to),
            'cf' => $r->cashFlow($from, $to),
            'ledger' => ! empty($p['account']) && Account::query()->whereKey($p['account'])->exists() ? $r->generalLedger((int) $p['account'], $from, $to) : [],
            'transactions' => $r->accountTransactions($from, $to, ['account_id' => $p['account'] ?? null, 'contact_id' => $p['contact'] ?? null,
                'cost_centre' => $p['cost_centre'] ?? null, 'type' => $p['type'] ?? null]),
            'daybook' => $r->dayBook($from, $to, ($p['source'] ?? null) ?: null),
            'ar' => $r->aging('receivables', $to),
            'ap' => $r->aging('payables', $to),
            'sales' => $r->byContact('sales', $from, $to),
            'purchases' => $r->byContact('purchases', $from, $to),
            'vat' => $r->vat($from, $to),
            'budget' => app(Planning::class)->budgetVsActual((int) AccountingSetting::current()->yearStart(Carbon::parse($from))->format('Y')),
            'costcentre' => $r->costCentreColumns($from, $to),
            'assets' => app(AssetService::class)->register($to),
            default => [],
        };
    }

    /** Columns for the P&L: one period, with comparatives, or split by month / quarter. */
    public function plColumns(string $from, string $to, string $compare, string $view, ?int $cc): array
    {
        $f = Carbon::parse($from);
        $t = Carbon::parse($to);
        $fmt = fn (Carbon $a, Carbon $b) => $a->isSameDay($a->copy()->startOfMonth()) && $b->isSameDay($b->copy()->endOfMonth()) && $a->isSameMonth($b)
            ? $a->format('M Y') : $a->format('j M y').' – '.$b->format('j M y');
        if (in_array($view, ['monthly', 'quarterly'], true)) {
            $step = $view === 'monthly' ? 1 : 3;
            $cols = [];
            for ($s = $f->copy()->startOfMonth(); $s->lte($t) && count($cols) < 24; $s->addMonths($step)) {
                $e = $s->copy()->addMonths($step)->subDay();
                $cols[] = ['label' => $step === 1 ? $s->format('M Y') : $s->format('M').'–'.$e->format('M Y'),
                    'from' => max($s->toDateString(), $from), 'to' => min($e->toDateString(), $to), 'cost_centre' => $cc];
            }
            $cols[] = ['label' => 'Total', 'from' => $from, 'to' => $to, 'cost_centre' => $cc];

            return $cols;
        }
        $cols = [['label' => $fmt($f, $t), 'from' => $from, 'to' => $to, 'cost_centre' => $cc]];
        if (in_array($compare, ['previous', 'both'], true)) {
            $months = $f->isSameDay($f->copy()->startOfMonth()) && $t->isSameDay($t->copy()->endOfMonth());
            if ($months) {
                $n = (int) round($f->diffInMonths($t->copy()->addDay()));
                $pf = $f->copy()->subMonths(max($n, 1));
                $pt = $f->copy()->subDay();
            } else {
                $days = (int) $f->diffInDays($t) + 1;
                $pt = $f->copy()->subDay();
                $pf = $pt->copy()->subDays($days - 1);
            }
            $cols[] = ['label' => 'Previous: '.$fmt($pf, $pt), 'from' => $pf->toDateString(), 'to' => $pt->toDateString(), 'cost_centre' => $cc];
        }
        if (in_array($compare, ['year', 'both'], true)) {
            $yf = $f->copy()->subYear();
            $yt = $t->copy()->subYear();
            $cols[] = ['label' => 'Last year: '.$fmt($yf, $yt), 'from' => $yf->toDateString(), 'to' => $yt->toDateString(), 'cost_centre' => $cc];
        }

        return $cols;
    }

    /** Spreadsheet rows for the CSV export. */
    public function csv(string $report, array $d): array
    {
        $rows = [[self::REPORTS[$report] ?? $report]];
        $sec = function (string $title, array $s) use (&$rows) {
            $rows[] = [$title];
            foreach ($s['rows'] ?? [] as $r) {
                $rows[] = [$r['code'] ?? '', $r['name'] ?? '', $r['amount'] ?? 0];
            }
            $rows[] = ['', 'Total '.$title, $s['total'] ?? 0];
        };
        switch ($report) {
            case 'pl':
            case 'costcentre':
                $rows[] = array_merge(['Code', 'Account'], array_column($d['columns'], 'label'));
                foreach ($d['sections'] as $s) {
                    $rows[] = [$s['title']];
                    foreach ($s['rows'] as $r) {
                        $rows[] = array_merge([$r['code'], $r['name']], $r['amounts']);
                    }
                    $rows[] = array_merge(['', 'Total '.$s['title']], $s['totals']);
                }
                $rows[] = array_merge(['', 'Gross profit'], $d['gross_profit']);
                $rows[] = array_merge(['', 'Operating profit'], $d['operating_profit']);
                $rows[] = array_merge(['', 'Net profit'], $d['net_profit']);
                break;
            case 'bs':
                $rows[] = array_merge(['Code', 'Account'], $d['dates']);
                foreach ($d['sections'] as $s) {
                    $rows[] = [$s['label']];
                    foreach ($s['rows'] as $r) {
                        $rows[] = array_merge([$r['code'], $r['name']], $r['amounts']);
                    }
                    $rows[] = array_merge(['', 'Total '.$s['label']], $s['totals']);
                }
                break;
            case 'tb':
                $rows[] = ['Code', 'Account', 'Debit', 'Credit'];
                foreach ($d['rows'] as $r) {
                    $rows[] = [$r['code'], $r['name'], $r['debit'], $r['credit']];
                }
                $rows[] = ['', 'Total', $d['total_debit'], $d['total_credit']];
                break;
            case 'cf':
                $rows[] = ['', 'Net profit', $d['net_profit']];
                foreach (['operating' => 'Operating activities', 'investing' => 'Investing activities', 'financing' => 'Financing activities'] as $k => $t) {
                    $sec($t, $d[$k]);
                }
                $rows[] = ['', 'Opening cash', $d['opening_cash']];
                $rows[] = ['', 'Net change', $d['net_change']];
                $rows[] = ['', 'Closing cash', $d['closing_cash']];
                break;
            case 'ledger':
                if ($d) {
                    $rows[] = [$d['account']['code'].' '.$d['account']['name']];
                    $rows[] = ['Date', 'Journal', 'Source', 'Reference', 'Description', 'Contact', 'Debit', 'Credit', 'Balance'];
                    $rows[] = ['', '', '', '', 'Opening balance', '', '', '', $d['opening_balance']];
                    foreach ($d['lines'] as $l) {
                        $rows[] = [$l['date'], $l['number'], $l['source'], $l['reference'], $l['description'], $l['contact'], $l['debit'], $l['credit'], $l['balance']];
                    }
                    $rows[] = ['', '', '', '', 'Closing balance', '', '', '', $d['closing_balance']];
                }
                break;
            case 'transactions':
                $rows[] = ['Date', 'Journal', 'Source', 'Account', 'Contact', 'Cost centre', 'Description', 'Reference', 'Debit', 'Credit'];
                foreach ($d['lines'] as $l) {
                    $rows[] = [$l['date'], $l['number'], $l['source'], $l['account'], $l['contact'], $l['cost_centre'], $l['description'], $l['reference'], $l['debit'], $l['credit']];
                }
                $rows[] = ['', '', '', '', '', '', '', 'Total', $d['total_debit'], $d['total_credit']];
                break;
            case 'daybook':
                $rows[] = ['Date', 'Journal', 'Source', 'Reference', 'Memo', 'Account', 'Contact', 'Description', 'Debit', 'Credit', 'Captured by'];
                foreach ($d['entries'] as $e) {
                    foreach ($e['lines'] as $l) {
                        $rows[] = [$e['date'], $e['number'], $e['source'], $e['reference'], $e['memo'], $l['account'], $l['contact'], $l['description'], $l['debit'], $l['credit'], $e['by']];
                    }
                }
                break;
            case 'ar':
            case 'ap':
                $rows[] = ['Contact', 'Current', '1-30', '31-60', '61-90', '90+', 'Total'];
                foreach ($d['rows'] as $r) {
                    $rows[] = [$r['contact'], $r['current'], $r['d30'], $r['d60'], $r['d90'], $r['d90plus'], $r['total']];
                }
                $t = $d['totals'];
                $rows[] = ['Total', $t['current'], $t['d30'], $t['d60'], $t['d90'], $t['d90plus'], $t['total']];
                break;
            case 'sales':
            case 'purchases':
                $rows[] = ['Contact', 'Documents', 'Gross (excl. VAT)', 'Credit notes', 'Net (excl. VAT)', 'VAT', 'Outstanding now', '% of total'];
                foreach ($d['rows'] as $r) {
                    $rows[] = [$r['contact'], $r['count'], $r['gross'], $r['credits'], $r['net'], $r['vat'], $r['outstanding'], $r['share']];
                }
                $t = $d['totals'];
                $rows[] = ['Total', $t['count'], $t['gross'], $t['credits'], $t['net'], $t['vat'], $t['outstanding'], ''];
                break;
            case 'vat':
                foreach (['Standard-rated supplies (excl.)' => $d['supplies']['standard_excl'], 'Zero-rated supplies' => $d['supplies']['zero_rated'], 'Exempt supplies' => $d['supplies']['exempt'],
                    'Output VAT' => $d['output_vat'], 'Standard-rated purchases (excl.)' => $d['purchases']['standard_excl'], 'Input VAT' => $d['input_vat'], 'Net VAT (payable + / refund -)' => $d['net_vat']] as $k => $v) {
                    $rows[] = [$k, $v];
                }
                break;
            case 'budget':
                $rows[] = ['Code', 'Account', 'Budget to date', 'Actual', 'Variance', '%', 'Full-year budget'];
                foreach ($d['rows'] as $r) {
                    $rows[] = [$r['code'], $r['name'], $r['budget'], $r['actual'], $r['variance'], $r['percent'], $r['full_year_budget']];
                }
                break;
            case 'exec':
                $rows[] = array_merge(['Measure'], $d['labels']);
                foreach (['income' => 'Income', 'cost_of_sales' => 'Cost of sales', 'gross_profit' => 'Gross profit', 'expenses' => 'Operating expenses', 'net_profit' => 'Net profit', 'gross_margin' => 'Gross margin %', 'net_margin' => 'Net margin %'] as $k => $label) {
                    $rows[] = array_merge([$label], array_column($d['columns'], $k));
                }
                foreach ($d['position'] as $k => $v) {
                    $rows[] = [str_replace('_', ' ', ucfirst($k)), $v];
                }
                break;
            case 'assets':
                $rows[] = ['No.', 'Asset', 'Category', 'Purchased', 'Method', 'Cost', 'Accumulated depreciation', 'Book value'];
                foreach ($d['rows'] as $r) {
                    $rows[] = [$r['number'], $r['name'], $r['category'], $r['purchase_date'], $r['method'], $r['cost'], $r['accumulated'], $r['book_value']];
                }
                $rows[] = ['', 'Total', '', '', '', $d['totals']['cost'], $d['totals']['accumulated'], $d['totals']['book_value']];
                break;
        }

        return $rows;
    }
}
