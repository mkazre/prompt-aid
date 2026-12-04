<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class AgedReceivablesReport extends ReportPage
{
    public const REPORT = 'ar';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationLabel = 'Aged receivables';

    protected static ?string $slug = 'accounting/reports/aged-receivables';

    protected static ?int $navigationSort = 9;
}
