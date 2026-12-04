<?php

namespace App\Filament\Resources\Accounting\Estimates;

use App\Filament\Resources\Accounting\Estimates\Pages\ManageQuotes;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Accounting\Support\EstimateResource;
use BackedEnum;
use UnitEnum;

class QuoteResource extends EstimateResource
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Quotes';

    protected static ?string $modelLabel = 'quote';

    protected static ?string $pluralModelLabel = 'quotes';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'accounting/quotes';

    public static function kind(): string
    {
        return 'quote';
    }

    public static function getPages(): array
    {
        return ['index' => ManageQuotes::route('/')];
    }
}
