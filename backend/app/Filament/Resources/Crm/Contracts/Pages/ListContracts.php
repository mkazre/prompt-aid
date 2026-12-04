<?php

namespace App\Filament\Resources\Crm\Contracts\Pages;

use App\Filament\Resources\Crm\Contracts\ContractResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListContracts extends ListRecords
{
    protected static string $resource = ContractResource::class;

    public function getSubheading(): ?string
    {
        return 'Agreements the customer signs online. We remind the owner before a contract ends, and auto-renewing ones extend themselves.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New contract')];
    }
}
