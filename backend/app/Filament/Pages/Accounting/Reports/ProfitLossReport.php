<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class ProfitLossReport extends ReportPage
{
    public const REPORT = 'pl';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-trending-up';

    protected static ?string $navigationLabel = 'Profit & loss';

    protected static ?string $slug = 'accounting/reports/profit-and-loss';

    protected static ?int $navigationSort = 2;
}
