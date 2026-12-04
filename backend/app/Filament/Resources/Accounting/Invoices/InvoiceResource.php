<?php

namespace App\Filament\Resources\Accounting\Invoices;

use App\Filament\Resources\Accounting\Invoices\Pages\ManageInvoices;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Accounting\Support\DocumentResource;
use App\Models\Accounting\Invoice;
use BackedEnum;
use UnitEnum;

class InvoiceResource extends DocumentResource
{
    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Invoices (sales)';

    protected static ?string $modelLabel = 'invoice';

    protected static ?string $pluralModelLabel = 'invoices';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'accounting/invoices';

    public static function kind(): string
    {
        return 'invoice';
    }

    public static function getPages(): array
    {
        return ['index' => ManageInvoices::route('/')];
    }
}
