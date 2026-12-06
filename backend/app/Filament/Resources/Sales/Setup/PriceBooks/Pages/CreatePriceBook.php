<?php

namespace App\Filament\Resources\Sales\Setup\PriceBooks\Pages;

use App\Filament\Resources\Sales\Setup\PriceBooks\PriceBookResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePriceBook extends CreateRecord
{
    protected static string $resource = PriceBookResource::class;

    protected function getRedirectUrl(): string
    {
        return PriceBookResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
