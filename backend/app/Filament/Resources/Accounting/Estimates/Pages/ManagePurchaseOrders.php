<?php

namespace App\Filament\Resources\Accounting\Estimates\Pages;

use App\Filament\Resources\Accounting\Estimates\PurchaseOrderResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePurchaseOrders extends ManageRecords
{
    protected static string $resource = PurchaseOrderResource::class;

    public function getSubheading(): ?string
    {
        return 'Orders placed with suppliers. Nothing is posted until the order is converted to a bill.';
    }

    protected function getHeaderActions(): array
    {
        return [PurchaseOrderResource::createAction()];
    }
}
