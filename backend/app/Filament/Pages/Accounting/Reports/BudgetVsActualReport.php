<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class BudgetVsActualReport extends ReportPage
{
    public const REPORT = 'budget';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    protected static ?string $navigationLabel = 'Budget vs actual';

    protected static ?string $slug = 'accounting/reports/budget-vs-actual';

    protected static ?int $navigationSort = 14;
}
