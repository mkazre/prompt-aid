<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class AccountTransactionsReport extends ReportPage
{
    public const REPORT = 'transactions';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationLabel = 'Account transactions';

    protected static ?string $slug = 'accounting/reports/account-transactions';

    protected static ?int $navigationSort = 7;
}
