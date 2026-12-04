<?php

namespace App\Filament\Pages\Accounting;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Services\Accounting\Planning;
use App\Services\Accounting\Reports;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Staff → Accounting → Reports: TB, P&L, balance sheet, cash flow, general ledger, aged debtors/creditors, VAT201, budget vs actual. */
class AccountingReports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Financial reports';

    protected static ?string $title = 'Financial reports';

    protected static ?string $slug = 'accounting/reports';

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.pages.accounting.reports';

    public const REPORTS = [
        'pl' => 'Profit & loss (income statement)',
        'bs' => 'Balance sheet',
        'tb' => 'Trial balance',
        'cf' => 'Cash flow statement',
        'ledger' => 'General ledger (account detail)',
        'ar' => 'Aged receivables (debtors)',
        'ap' => 'Aged payables (creditors)',
        'vat' => 'VAT201 summary',
        'budget' => 'Budget vs actual',
    ];

    #[Url]
    public string $report = 'pl';

    #[Url]
    public ?string $account = null;

    public ?string $from = null;

    public ?string $to = null;

    public bool $compare = false;

    public static function canAccess(): bool
    {
        return Acc::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $start = AccountingSetting::current()->yearStart(now());
        $this->from ??= $this->report === 'vat' ? now()->startOfMonth()->subMonthNoOverflow()->toDateString() : $start->toDateString();
        $this->to ??= now()->toDateString();
        if (! isset(self::REPORTS[$this->report])) {
            $this->report = 'pl';
        }
    }

    /** Dates the user typed may be empty / malformed: fall back sensibly. */
    protected function range(): array
    {
        $from = $this->safeDate($this->from) ?? AccountingSetting::current()->yearStart(now())->toDateString();
        $to = $this->safeDate($this->to) ?? now()->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    protected function safeDate(?string $v): ?string
    {
        try {
            return $v ? Carbon::parse($v)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function data(): array
    {
        $r = app(Reports::class);
        [$from, $to] = $this->range();

        return match ($this->report) {
            'tb' => $r->trialBalance($to),
            'bs' => $r->balanceSheet($to),
            'cf' => $r->cashFlow($from, $to),
            'ledger' => $this->account && Account::query()->whereKey($this->account)->exists() ? $r->generalLedger((int) $this->account, $from, $to) : [],
            'ar' => $r->aging('receivables', $to),
            'ap' => $r->aging('payables', $to),
            'vat' => $r->vat($from, $to),
            // The financial year that contains "from".
            'budget' => app(Planning::class)->budgetVsActual((int) AccountingSetting::current()->yearStart(Carbon::parse($from))->format('Y')),
            default => $r->profitAndLoss($from, $to, $this->compare),
        };
    }

    protected function getViewData(): array
    {
        [$from, $to] = $this->range();

        return [
            'data' => $this->data(),
            'reports' => self::REPORTS,
            'accounts' => Account::options(activeOnly: false),
            'needsFrom' => in_array($this->report, ['pl', 'cf', 'ledger', 'vat', 'budget'], true),
            'fromLabel' => Carbon::parse($from)->format('j M Y'),
            'toLabel' => Carbon::parse($to)->format('j M Y'),
        ];
    }

    /** CSV of the report on screen. */
    public function downloadCsv(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $rows = $this->csvRows($this->data());
        $name = 'promptaid-'.$this->report.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $row));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function csvRows(array $d): array
    {
        $rows = [[self::REPORTS[$this->report]]];
        $section = function (string $title, array $sec) use (&$rows) {
            $rows[] = [$title];
            foreach ($sec['rows'] ?? [] as $r) {
                $rows[] = [$r['code'] ?? '', $r['name'] ?? '', $r['amount'] ?? 0];
            }
            $rows[] = ['', 'Total '.$title, $sec['total'] ?? 0];
        };
        switch ($this->report) {
            case 'tb':
                $rows[] = ['Code', 'Account', 'Debit', 'Credit'];
                foreach ($d['rows'] as $r) {
                    $rows[] = [$r['code'], $r['name'], $r['debit'], $r['credit']];
                }
                $rows[] = ['', 'Total', $d['total_debit'], $d['total_credit']];
                break;
            case 'pl':
                foreach (['income' => 'Income', 'cost_of_sales' => 'Cost of sales', 'operating_expenses' => 'Operating expenses', 'other_income' => 'Other income', 'other_expenses' => 'Other expenses'] as $k => $t) {
                    $section($t, $d[$k]);
                }
                $rows[] = ['', 'Gross profit', $d['gross_profit']];
                $rows[] = ['', 'Operating profit', $d['operating_profit']];
                $rows[] = ['', 'Net profit', $d['net_profit']];
                break;
            case 'bs':
                foreach (array_merge($d['assets'], $d['liabilities']) as $g) {
                    $section($g['label'], $g);
                }
                $section('Equity', $d['equity']);
                $rows[] = ['', 'Total assets', $d['total_assets']];
                $rows[] = ['', 'Total liabilities & equity', $d['total_liabilities_and_equity']];
                break;
            case 'cf':
                $rows[] = ['', 'Net profit', $d['net_profit']];
                foreach (['operating' => 'Operating activities', 'investing' => 'Investing activities', 'financing' => 'Financing activities'] as $k => $t) {
                    $section($t, $d[$k]);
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
            case 'ar':
            case 'ap':
                $rows[] = ['Contact', 'Current', '1-30', '31-60', '61-90', '90+', 'Total'];
                foreach ($d['rows'] as $r) {
                    $rows[] = [$r['contact'], $r['current'], $r['d30'], $r['d60'], $r['d90'], $r['d90plus'], $r['total']];
                }
                $t = $d['totals'];
                $rows[] = ['Total', $t['current'], $t['d30'], $t['d60'], $t['d90'], $t['d90plus'], $t['total']];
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
        }

        return $rows;
    }
}
