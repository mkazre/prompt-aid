<?php

namespace App\Filament\Resources\CareCategories\Pages;

use App\Filament\Resources\CareCategories\CareCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCareCategories extends ListRecords
{
    protected static string $resource = CareCategoryResource::class;

    protected ?string $subheading = 'The round icons on the website. Drag to reorder.';

    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        parent::reorderTable($order, $draggedRecordKey);
        // Reordering is a bulk update (no model events), so refresh the website's copy here.
        \Illuminate\Support\Facades\Cache::forget(\App\Models\CareCategory::CACHE_KEY);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add category')];
    }
}
