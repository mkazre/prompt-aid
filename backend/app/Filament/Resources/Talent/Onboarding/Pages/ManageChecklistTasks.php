<?php

namespace App\Filament\Resources\Talent\Onboarding\Pages;

use App\Filament\Resources\Talent\Onboarding\ChecklistResource;
use App\Filament\Resources\Talent\Onboarding\ChecklistTaskResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageChecklistTasks extends ManageRecords
{
    protected static string $resource = ChecklistTaskResource::class;

    protected static ?string $title = 'Onboarding & offboarding tasks';

    public function getSubheading(): ?string
    {
        return 'HR can complete any task. Manager and employee tasks also appear in their My workspace → My tasks.';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('back')->label('Checklists')->icon('heroicon-o-arrow-left')->color('gray')->url(fn () => ChecklistResource::getUrl('index'))];
    }
}
