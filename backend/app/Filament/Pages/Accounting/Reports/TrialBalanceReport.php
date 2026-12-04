<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class TrialBalanceReport extends ReportPage
{
    public const REPORT = 'tb';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $navigationLabel = 'Trial balance';

    protected static ?string $slug = 'accounting/reports/trial-balance';

    protected static ?int $navigationSort = 4;
}
