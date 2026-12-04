<?php

namespace App\Filament\Resources\Talent\Onboarding\Pages;

use App\Filament\Resources\Talent\ChecklistTemplates\ChecklistTemplateResource;
use App\Filament\Resources\Talent\Onboarding\ChecklistResource;
use App\Filament\Resources\Talent\Onboarding\ChecklistTaskResource;
use App\Services\Hr\TalentCatalogue;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageChecklists extends ManageRecords
{
    protected static string $resource = ChecklistResource::class;

    public function mount(): void
    {
        parent::mount();
        TalentCatalogue::ensure();
    }

    public function getSubheading(): ?string
    {
        return 'Hiring someone from Applicants starts onboarding automatically; terminating starts offboarding. Employees and managers tick off their own tasks in My workspace → My tasks.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('allTasks')->label('All open tasks')->icon('heroicon-o-list-bullet')->color('gray')->url(fn () => ChecklistTaskResource::getUrl('index')),
            Action::make('templates')->label('Checklist templates')->icon('heroicon-o-document-duplicate')->color('gray')->url(fn () => ChecklistTemplateResource::getUrl('index')),
            ChecklistResource::startAction(),
        ];
    }
}
