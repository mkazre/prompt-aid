<?php

namespace App\Filament\Pages\Accounting\Reports;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Accounting\CostCentre;
use App\Models\Accounting\JournalEntry;
use App\Services\Accounting\ReportBuilder;
use Carbon\Carbon;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Base for every Accounting report screen (one menu item per report under "Accounting reports"). */
abstract class ReportPage extends Page
{
    /** Key in ReportBuilder::REPORTS. */
    public const REPORT = '';

    protected static string|UnitEnum|null $navigationGroup = Acc::REPORTS_GROUP;

    protected string $view = 'filament.pages.accounting.report';

    #[Url]
    public string $period = '';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    #[Url]
    public string $compare = 'none';

    #[Url]
    public string $mode = 'single';

    #[Url]
    public ?string $account = null;

    #[Url]
    public ?string $contact = null;

    #[Url]
    public ?string $costCentre = null;

    #[Url]
    public ?string $source = null;

    #[Url]
    public ?string $type = null;

    public static function canAccess(): bool
    {
        return Acc::can('view');
    }

    public function getTitle(): string
    {
        return ReportBuilder::REPORTS[static::REPORT];
    }

    public static function isPeriod(): bool
    {
        return in_array(static::REPORT, ReportBuilder::PERIOD_REPORTS, true);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        if (! $this->from && ! $this->to) {
            $this->period = $this->period ?: (static::REPORT === 'vat' ? 'last_month' : (static::isPeriod() ? 'this_year' : 'custom'));
            $this->applyPreset();
            if (! static::isPeriod()) {
                $this->to = now()->toDateString();
            }
        }
        $this->period = $this->period ?: 'custom';
    }

    public function updatedPeriod(): void
    {
        $this->applyPreset();
    }

    public function updatedFrom(): void
    {
        $this->period = 'custom';
    }

    public function updatedTo(): void
    {
        $this->period = 'custom';
    }

    protected function applyPreset(): void
    {
        if ($range = ReportBuilder::presetRange($this->period)) {
            [$f, $t] = $range;
            $this->from = $f->toDateString();
            // "As at" reports: end of the chosen period, but never in the future.
            $this->to = static::isPeriod() ? $t->toDateString() : min($t->toDateString(), now()->toDateString());
        }
    }

    protected function safeDate(?string $v): ?string
    {
        try {
            return $v ? Carbon::parse($v)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function params(): array
    {
        $from = $this->safeDate($this->from) ?? AccountingSetting::current()->yearStart(now())->toDateString();
        $to = $this->safeDate($this->to) ?? now()->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from, 'to' => $to, 'compare' => $this->compare, 'view' => $this->mode,
            'account' => $this->account ? (int) $this->account : null, 'contact' => $this->contact ? (int) $this->contact : null,
            'cost_centre' => $this->costCentre, 'source' => $this->source, 'type' => $this->type,
        ];
    }

    public function data(): array
    {
        return app(ReportBuilder::class)->build(static::REPORT, $this->params());
    }

    protected function getViewData(): array
    {
        $p = $this->params();
        $r = static::REPORT;

        return [
            'report' => $r,
            'data' => $this->data(),
            'isPeriod' => static::isPeriod(),
            'presets' => ReportBuilder::PRESETS,
            'rangeLabel' => static::isPeriod()
                ? Carbon::parse($p['from'])->format('j M Y').' to '.Carbon::parse($p['to'])->format('j M Y')
                : 'As at '.Carbon::parse($p['to'])->format('j M Y'),
            'filters' => [
                'compare' => match ($r) {
                    'pl' => ['none' => 'No comparison', 'previous' => 'Previous period', 'year' => 'Same period last year', 'both' => 'Previous period + last year'],
                    'bs' => ['none' => 'No comparison', 'previous' => 'Previous month-end', 'year' => 'A year earlier', 'both' => 'Previous month-end + a year earlier'],
                    default => null,
                },
                'mode' => $r === 'pl' ? ['single' => 'Totals for the period', 'monthly' => 'Month by month', 'quarterly' => 'Quarter by quarter'] : null,
                'account' => in_array($r, ['ledger', 'transactions'], true) ? Account::options(activeOnly: false) : null,
                'type' => $r === 'transactions' ? ['' => 'All account types'] + array_map('ucfirst', array_combine(Account::TYPES, Account::TYPES)) : null,
                'contact' => $r === 'transactions' ? Contact::options() : null,
                'costCentre' => in_array($r, ['pl', 'transactions'], true) && CostCentre::query()->exists() ? ['' => 'All cost centres', '0' => 'Unassigned'] + CostCentre::options(false) : null,
                'source' => $r === 'daybook' ? ['' => 'All sources', 'manual' => 'Manual journals', JournalEntry::SOURCE_PLATFORM => 'Platform (marketplace)',
                    JournalEntry::SOURCE_PAYOUT => 'Provider payouts', \App\Models\Accounting\Invoice::class => 'Invoices', \App\Models\Accounting\Bill::class => 'Bills',
                    \App\Models\Accounting\Payment::class => 'Payments', \App\Models\Accounting\CreditNote::class => 'Credit notes', \App\Models\Accounting\PayrollRun::class => 'Payroll',
                    JournalEntry::SOURCE_TRANSFER => 'Bank transfers', JournalEntry::SOURCE_DEPRECIATION => 'Depreciation', \App\Models\Accounting\FixedAsset::class => 'Fixed assets',
                    JournalEntry::SOURCE_OPENING => 'Opening balances', JournalEntry::SOURCE_YEAR_END => 'Year-end close'] : null,
            ],
            'printUrl' => route('accounting.print.report', array_filter(['report' => $r] + $p, fn ($v) => $v !== null && $v !== '')),
            'ledgerUrl' => fn ($id) => GeneralLedgerReport::getUrl(['account' => $id, 'from' => $p['from'], 'to' => $p['to'], 'period' => 'custom']),
        ];
    }

    public function downloadCsv(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $rows = app(ReportBuilder::class)->csv(static::REPORT, $this->data());
        $name = 'promptaid-'.static::REPORT.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $row));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
