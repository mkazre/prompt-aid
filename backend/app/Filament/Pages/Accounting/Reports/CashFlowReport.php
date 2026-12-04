<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class CashFlowReport extends ReportPage
{
    public const REPORT = 'cf';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationLabel = 'Cash flow statement';

    protected static ?string $slug = 'accounting/reports/cash-flow';

    protected static ?int $navigationSort = 5;
}
