<?php

namespace App\Filament\Resources\Accounting\Estimates\Pages;

use App\Filament\Resources\Accounting\Estimates\QuoteResource;
use Filament\Resources\Pages\ManageRecords;

class ManageQuotes extends ManageRecords
{
    protected static string $resource = QuoteResource::class;

    public function getSubheading(): ?string
    {
        return 'Quotes to customers (corporates, sponsors, practices). They do not touch the books until converted to an invoice.';
    }

    protected function getHeaderActions(): array
    {
        return [QuoteResource::createAction()];
    }
}
