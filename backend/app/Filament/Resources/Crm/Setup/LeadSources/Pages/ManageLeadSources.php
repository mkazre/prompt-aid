<?php

namespace App\Filament\Resources\Crm\Setup\LeadSources\Pages;

use App\Filament\Resources\Crm\Setup\LeadSources\LeadSourceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLeadSources extends ManageRecords
{
    protected static string $resource = LeadSourceResource::class;

    public function getSubheading(): ?string
    {
        return 'Where leads come from, for the "leads by source" report. Website enquiries and provider applications are tagged automatically.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New source')->modalWidth('3xl')];
    }
}
