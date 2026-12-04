<?php

namespace App\Filament\Resources\Crm\Setup\Items\Pages;

use App\Filament\Resources\Crm\Setup\Items\ItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageItems extends ManageRecords
{
    protected static string $resource = ItemResource::class;

    public function getSubheading(): ?string
    {
        return 'Your price list. Pick an item on a proposal line to fill in its description, price, VAT and income account.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New item')->modalWidth('3xl')];
    }
}
