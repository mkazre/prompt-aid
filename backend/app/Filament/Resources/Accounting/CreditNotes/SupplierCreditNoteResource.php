<?php

namespace App\Filament\Resources\Accounting\CreditNotes;

use App\Filament\Resources\Accounting\CreditNotes\Pages\ManageSupplierCreditNotes;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Accounting\Support\CreditNoteResource;
use BackedEnum;
use UnitEnum;

class SupplierCreditNoteResource extends CreditNoteResource
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-left';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Supplier credits';

    protected static ?string $modelLabel = 'supplier credit';

    protected static ?string $pluralModelLabel = 'supplier credits';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'accounting/supplier-credits';

    public static function kind(): string
    {
        return 'supplier';
    }

    public static function getPages(): array
    {
        return ['index' => ManageSupplierCreditNotes::route('/')];
    }
}
