<?php

namespace App\Filament\Resources\Crm\Setup\LeadStatuses\Pages;

use App\Filament\Resources\Crm\Setup\LeadStatuses\LeadStatusResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLeadStatuses extends ManageRecords
{
    protected static string $resource = LeadStatusResource::class;

    public function getSubheading(): ?string
    {
        return 'The columns of the leads board, left to right. Won and lost are not stages: a lead leaves the board when you mark it won (it becomes a customer) or lost.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New stage')->modalWidth('3xl')];
    }
}
