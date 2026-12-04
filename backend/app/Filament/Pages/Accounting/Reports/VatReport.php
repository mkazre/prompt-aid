<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class VatReport extends ReportPage
{
    public const REPORT = 'vat';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?string $navigationLabel = 'VAT201 report';

    protected static ?string $slug = 'accounting/reports/vat';

    protected static ?int $navigationSort = 13;
}
