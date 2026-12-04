<?php

namespace App\Filament\Resources\Accounting\Bills\Pages;

use App\Filament\Resources\Accounting\Bills\BillResource;
use Filament\Resources\Pages\ManageRecords;

class ManageBills extends ManageRecords
{
    protected static string $resource = BillResource::class;

    public function getSubheading(): ?string
    {
        return 'Supplier invoices Prompt Aid has to pay: hosting, SMS, rent, marketing, professional fees…';
    }

    protected function getHeaderActions(): array
    {
        return [BillResource::createAction()];
    }
}
