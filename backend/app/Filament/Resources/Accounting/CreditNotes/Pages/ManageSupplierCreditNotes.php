<?php

namespace App\Filament\Resources\Accounting\CreditNotes\Pages;

use App\Filament\Resources\Accounting\CreditNotes\SupplierCreditNoteResource;
use Filament\Resources\Pages\ManageRecords;

class ManageSupplierCreditNotes extends ManageRecords
{
    protected static string $resource = SupplierCreditNoteResource::class;

    public function getSubheading(): ?string
    {
        return 'Credits received from suppliers: reduce what Prompt Aid owes (apply to bills) or record the refund.';
    }

    protected function getHeaderActions(): array
    {
        return [SupplierCreditNoteResource::createAction()];
    }
}
