<?php

namespace App\Filament\Resources\Accounting\CreditNotes\Pages;

use App\Filament\Resources\Accounting\CreditNotes\CustomerCreditNoteResource;
use Filament\Resources\Pages\ManageRecords;

class ManageCustomerCreditNotes extends ManageRecords
{
    protected static string $resource = CustomerCreditNoteResource::class;

    public function getSubheading(): ?string
    {
        return 'Credits given to customers: reduce what they owe (apply to invoices) or refund them. Bad-debt write-offs from Invoices appear here too.';
    }

    protected function getHeaderActions(): array
    {
        return [CustomerCreditNoteResource::createAction()];
    }
}
