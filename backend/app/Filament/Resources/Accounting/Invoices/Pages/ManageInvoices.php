<?php

namespace App\Filament\Resources\Accounting\Invoices\Pages;

use App\Filament\Resources\Accounting\Invoices\InvoiceResource;
use Filament\Resources\Pages\ManageRecords;

class ManageInvoices extends ManageRecords
{
    protected static string $resource = InvoiceResource::class;

    public function getSubheading(): ?string
    {
        return 'Money owed to Prompt Aid by customers (corporates, sponsors, practices invoiced directly). Marketplace patient payments post automatically and do not need invoices.';
    }

    protected function getHeaderActions(): array
    {
        return [InvoiceResource::createAction()];
    }
}
