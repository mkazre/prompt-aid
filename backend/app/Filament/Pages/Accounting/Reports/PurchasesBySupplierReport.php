<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class PurchasesBySupplierReport extends ReportPage
{
    public const REPORT = 'purchases';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationLabel = 'Purchases by supplier';

    protected static ?string $slug = 'accounting/reports/purchases-by-supplier';

    protected static ?int $navigationSort = 12;
}
