<?php

namespace App\Filament\Pages\Accounting\Reports;

use BackedEnum;

class JournalReport extends ReportPage
{
    public const REPORT = 'daybook';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Journal report (day book)';

    protected static ?string $slug = 'accounting/reports/journal-report';

    protected static ?int $navigationSort = 8;
}
