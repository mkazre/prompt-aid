<?php

namespace App\Filament\Resources\Crm\Setup\ContractTypes\Pages;

use App\Filament\Resources\Crm\Setup\ContractTypes\ContractTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageContractTypes extends ManageRecords
{
    protected static string $resource = ContractTypeResource::class;

    public function getSubheading(): ?string
    {
        return 'Each type has a template the contract starts from. The templates are starting points: have your attorney check them before you use them.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New contract type')->modalWidth('5xl')];
    }
}
