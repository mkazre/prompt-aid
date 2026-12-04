<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class FixedAssetRegisterReport extends ReportPage
{
    public const REPORT = 'assets';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static ?string $navigationLabel = 'Fixed asset register';

    protected static ?string $slug = 'accounting/reports/fixed-asset-register';

    protected static ?int $navigationSort = 16;
}
