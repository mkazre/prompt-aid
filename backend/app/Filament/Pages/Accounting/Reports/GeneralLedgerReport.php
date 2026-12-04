<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class GeneralLedgerReport extends ReportPage
{
    public const REPORT = 'ledger';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $navigationLabel = 'General ledger';

    protected static ?string $slug = 'accounting/reports/general-ledger';

    protected static ?int $navigationSort = 6;
}
