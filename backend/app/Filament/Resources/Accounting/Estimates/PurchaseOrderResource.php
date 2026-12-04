<?php

namespace App\Filament\Resources\Accounting\Estimates;

use App\Filament\Resources\Accounting\Estimates\Pages\ManagePurchaseOrders;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Accounting\Support\EstimateResource;
use BackedEnum;
use UnitEnum;

class PurchaseOrderResource extends EstimateResource
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Purchase orders';

    protected static ?string $modelLabel = 'purchase order';

    protected static ?string $pluralModelLabel = 'purchase orders';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'accounting/purchase-orders';

    public static function kind(): string
    {
        return 'purchase_order';
    }

    public static function getPages(): array
    {
        return ['index' => ManagePurchaseOrders::route('/')];
    }
}
