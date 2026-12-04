<?php

namespace App\Filament\Pages\Accounting;

use App\Filament\Resources\Accounting\Banking\BankTransactionResource;
use App\Filament\Resources\Accounting\Bills\BillResource;
use App\Filament\Resources\Accounting\Invoices\InvoiceResource;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\BankTransaction;
use App\Models\Accounting\Bill;
use App\Models\Accounting\Invoice;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\PlatformBridge;
use App\Services\Accounting\Reports;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/** Staff → Accounting → Dashboard: cash, debtors, creditors, profit, VAT, and how the marketplace is flowing into the books. */
class AccountingDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Accounting dashboard';

    protected static ?string $title = 'Accounting';

    protected static ?string $slug = 'accounting';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.accounting.dashboard';

    public static function canAccess(): bool
    {
        return Acc::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        ChartOfAccounts::ensure();
    }

    protected function getViewData(): array
    {
        $reports = app(Reports::class);
        $today = now();
        $settings = AccountingSetting::current();
        $yearStart = $settings->yearStart($today)->toDateString();
        $mtd = $reports->profitAndLoss($today->copy()->startOfMonth()->toDateString(), $today->toDateString());
        $ytd = $reports->profitAndLoss($yearStart, $today->toDateString());
        $receivable = Invoice::query()->whereIn('status', ['approved', 'partial'])->get();
        $payable = Bill::query()->whereIn('status', ['approved', 'partial'])->get();
        $banks = Account::query()->bank()->where('is_active', true)->orderBy('code')->get();

        $months = collect(range(11, 0))->map(function ($i) use ($reports, $today) {
            $s = $today->copy()->startOfMonth()->subMonthsNoOverflow($i);
            $end = $i === 0 ? $today->toDateString() : $s->copy()->endOfMonth()->toDateString();
            $pl = $reports->profitAndLoss($s->toDateString(), $end);
            $income = $pl['income']['total'] + $pl['other_income']['total'];
            $expenses = $pl['cost_of_sales']['total'] + $pl['operating_expenses']['total'] + $pl['other_expenses']['total'];

            return ['label' => $s->format('M y'), 'income' => round($income, 2), 'expenses' => round($expenses, 2), 'net' => round($income - $expenses, 2)];
        })->values()->all();

        $providerPayables = Account::query()->where('system_key', 'provider_payables')->first();
        $transit = Account::query()->where('system_key', 'payouts_in_transit')->first();
        $gateway = Account::query()->where('system_key', 'gateway_clearing')->first();
        $vatFrom = $today->copy()->subMonthsNoOverflow(($today->month - 1) % 2)->startOfMonth()->toDateString(); // 2-monthly VAT periods

        return [
            'banks' => $banks->map(fn ($a) => ['name' => $a->name, 'balance' => $reports->balance($a), 'gateway' => $a->system_key === 'gateway_clearing'])->all(),
            'cash' => round($banks->where('system_key', '!=', 'gateway_clearing')->sum(fn ($a) => $reports->balance($a)), 2),
            'gateway' => $gateway ? $reports->balance($gateway) : 0,
            'receivable' => round($receivable->sum(fn ($d) => $d->balanceDue()), 2),
            'receivableOverdue' => round($receivable->filter->isOverdue()->sum(fn ($d) => $d->balanceDue()), 2),
            'payable' => round($payable->sum(fn ($d) => $d->balanceDue()), 2),
            'payableOverdue' => round($payable->filter->isOverdue()->sum(fn ($d) => $d->balanceDue()), 2),
            'providersOwed' => $providerPayables ? $reports->balance($providerPayables) : 0,
            'payoutsInTransit' => $transit ? $reports->balance($transit) : 0,
            'mtd' => $mtd, 'ytd' => $ytd, 'yearStart' => $yearStart,
            'months' => $months,
            'topExpenses' => collect($ytd['operating_expenses']['rows'])->concat($ytd['cost_of_sales']['rows'])->sortByDesc('amount')->take(6)->values()->all(),
            'incomeMix' => collect($ytd['income']['rows'])->concat($ytd['other_income']['rows'])->sortByDesc('amount')->take(8)->values()->all(),
            'vat' => $settings->vat_registered ? $reports->vat($vatFrom, $today->toDateString()) : null,
            'unmatched' => BankTransaction::query()->where('status', 'unmatched')->count(),
            'settings' => $settings,
            'pending' => app(PlatformBridge::class)->pendingCount(),
            'reportLinks' => collect([
                \App\Filament\Pages\Accounting\Reports\ExecutiveSummaryReport::class, \App\Filament\Pages\Accounting\Reports\ProfitLossReport::class,
                \App\Filament\Pages\Accounting\Reports\BalanceSheetReport::class, \App\Filament\Pages\Accounting\Reports\TrialBalanceReport::class,
                \App\Filament\Pages\Accounting\Reports\CashFlowReport::class, \App\Filament\Pages\Accounting\Reports\GeneralLedgerReport::class,
                \App\Filament\Pages\Accounting\Reports\JournalReport::class, \App\Filament\Pages\Accounting\Reports\AgedReceivablesReport::class,
                \App\Filament\Pages\Accounting\Reports\AgedPayablesReport::class, \App\Filament\Pages\Accounting\Reports\VatReport::class,
            ])->map(fn ($p) => ['label' => $p::getNavigationLabel(), 'url' => $p::getUrl(), 'icon' => $p::getNavigationIcon()])->all(),
            'workLinks' => collect([
                [\App\Filament\Resources\Accounting\Invoices\InvoiceResource::class, 'Invoices'], [\App\Filament\Resources\Accounting\Estimates\QuoteResource::class, 'Quotes'],
                [\App\Filament\Resources\Accounting\Bills\BillResource::class, 'Bills'], [\App\Filament\Resources\Accounting\Payments\PaymentResource::class, 'Payments'],
                [\App\Filament\Resources\Accounting\Banking\BankTransactionResource::class, 'Banking'], [\App\Filament\Resources\Accounting\Journals\JournalResource::class, 'Journals'],
            ])->map(fn ($r) => ['label' => $r[1], 'url' => $r[0]::getUrl('index'), 'icon' => $r[0]::getNavigationIcon()])->all(),
            'urls' => [
                'invoices' => InvoiceResource::getUrl('index'), 'bills' => BillResource::getUrl('index'), 'banking' => BankTransactionResource::getUrl('index'),
                'reports' => \App\Filament\Pages\Accounting\Reports\ExecutiveSummaryReport::getUrl(), 'settings' => Acc::can('manage') ? AccountingSettingsPage::getUrl() : null,
            ],
        ];
    }
}
