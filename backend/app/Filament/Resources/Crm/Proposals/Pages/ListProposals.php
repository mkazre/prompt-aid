<?php

namespace App\Filament\Resources\Crm\Proposals\Pages;

use App\Filament\Resources\Crm\Proposals\ProposalResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProposals extends ListRecords
{
    protected static string $resource = ProposalResource::class;

    public function getSubheading(): ?string
    {
        return 'Send a link: the customer reads the proposal online and accepts it with a signature, or declines it. Accepted proposals become a quote or invoice in Accounting.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New proposal')];
    }
}
