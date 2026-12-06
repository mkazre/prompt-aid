<?php

namespace App\Filament\Resources\Sales\Setup\PriceBooks\Pages;

use App\Filament\Resources\Sales\Setup\PriceBooks\PriceBookResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPriceBooks extends ListRecords
{
    protected static string $resource = PriceBookResource::class;

    public function getSubheading(): ?string
    {
        return 'A product that is not in a book sells at its catalogue price (CRM setup → Products & services). Reps can\'t change book prices; managers can.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New price book')];
    }
}
