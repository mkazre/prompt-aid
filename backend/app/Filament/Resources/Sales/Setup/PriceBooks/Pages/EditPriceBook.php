<?php

namespace App\Filament\Resources\Sales\Setup\PriceBooks\Pages;

use App\Filament\Resources\Sales\Setup\PriceBooks\PriceBookResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPriceBook extends EditRecord
{
    protected static string $resource = PriceBookResource::class;

    public function getTitle(): string
    {
        return 'Price book: '.$this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->modalDescription('Books used on a deal, and the default book, can\'t be deleted: switch them off instead.')];
    }
}
