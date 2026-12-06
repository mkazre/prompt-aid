<?php

namespace App\Filament\Resources\CareCategories\Pages;

use App\Filament\Resources\CareCategories\CareCategoryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCareCategory extends EditRecord
{
    protected static string $resource = CareCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->visible(fn () => ! $this->record->isBuiltIn())];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->record->isBuiltIn()) {
            unset($data['url']);
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
