<?php

namespace App\Filament\Resources\Accounting\Contacts\Pages;

use App\Filament\Resources\Accounting\Contacts\ContactResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageContacts extends ManageRecords
{
    protected static string $resource = ContactResource::class;

    public function getSubheading(): ?string
    {
        return 'Customers you invoice and suppliers you pay. Doctors, practices, pharmacies, partners and drivers are added automatically when the marketplace posts money for them.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New contact')];
    }
}
