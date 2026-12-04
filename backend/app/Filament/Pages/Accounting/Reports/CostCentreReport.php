<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class CostCentreReport extends ReportPage
{
    public const REPORT = 'costcentre';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $navigationLabel = 'P&L by cost centre';

    protected static ?string $slug = 'accounting/reports/cost-centres';

    protected static ?int $navigationSort = 15;
}
