<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class SalesByCustomerReport extends ReportPage
{
    public const REPORT = 'sales';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Sales by customer';

    protected static ?string $slug = 'accounting/reports/sales-by-customer';

    protected static ?int $navigationSort = 11;
}
