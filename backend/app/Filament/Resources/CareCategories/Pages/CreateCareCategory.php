<?php

namespace App\Filament\Resources\CareCategories\Pages;

use App\Filament\Resources\CareCategories\CareCategoryResource;
use App\Models\CareCategory;
use Filament\Resources\Pages\CreateRecord;

class CreateCareCategory extends CreateRecord
{
    protected static string $resource = CareCategoryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['key'] = null;
        $data['sort'] = (int) CareCategory::query()->max('sort') + 10;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
