<?php

namespace App\Filament\Resources\Accounting\Bills;

use App\Filament\Resources\Accounting\Bills\Pages\ManageBills;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Accounting\Support\DocumentResource;
use App\Models\Accounting\Bill;
use BackedEnum;
use UnitEnum;

class BillResource extends DocumentResource
{
    protected static ?string $model = Bill::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-minus';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Bills (purchases)';

    protected static ?string $modelLabel = 'bill';

    protected static ?string $pluralModelLabel = 'bills';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'accounting/bills';

    public static function kind(): string
    {
        return 'bill';
    }

    public static function getPages(): array
    {
        return ['index' => ManageBills::route('/')];
    }
}
