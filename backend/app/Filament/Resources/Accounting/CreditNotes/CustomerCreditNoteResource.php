<?php

namespace App\Filament\Resources\Accounting\CreditNotes;

use App\Filament\Resources\Accounting\CreditNotes\Pages\ManageCustomerCreditNotes;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Accounting\Support\CreditNoteResource;
use BackedEnum;
use UnitEnum;

class CustomerCreditNoteResource extends CreditNoteResource
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-refund';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Credit notes (customers)';

    protected static ?string $modelLabel = 'credit note';

    protected static ?string $pluralModelLabel = 'credit notes';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'accounting/credit-notes';

    public static function kind(): string
    {
        return 'customer';
    }

    public static function getPages(): array
    {
        return ['index' => ManageCustomerCreditNotes::route('/')];
    }
}
