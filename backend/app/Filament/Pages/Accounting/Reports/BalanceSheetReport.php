<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class BalanceSheetReport extends ReportPage
{
    public const REPORT = 'bs';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationLabel = 'Balance sheet';

    protected static ?string $slug = 'accounting/reports/balance-sheet';

    protected static ?int $navigationSort = 3;
}
