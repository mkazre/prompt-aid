<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class AgedPayablesReport extends ReportPage
{
    public const REPORT = 'ap';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationLabel = 'Aged payables';

    protected static ?string $slug = 'accounting/reports/aged-payables';

    protected static ?int $navigationSort = 10;
}
