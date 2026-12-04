<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class ExecutiveSummaryReport extends ReportPage
{
    public const REPORT = 'exec';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationLabel = 'Executive summary';

    protected static ?string $slug = 'accounting/reports/summary';

    protected static ?int $navigationSort = 1;
}
