<?php

namespace App\Filament\Resources\Talent\ChecklistTemplates\Pages;

use App\Filament\Resources\Talent\ChecklistTemplates\ChecklistTemplateResource;
use App\Models\Hr\ChecklistTemplate;
use App\Services\Hr\TalentCatalogue;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageChecklistTemplates extends ManageRecords
{
    protected static string $resource = ChecklistTemplateResource::class;

    public function mount(): void
    {
        parent::mount();
        TalentCatalogue::ensure();
    }

    public function getSubheading(): ?string
    {
        return 'Edit the standard lists or add your own (e.g. a clinical onboarding for one department). Changes apply to checklists started afterwards.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New template')->modalWidth('5xl')->after(fn (ChecklistTemplate $record) => self::oneDefault($record))];
    }

    /** Only one default per kind and department. */
    public static function oneDefault(ChecklistTemplate $t): void
    {
        if ($t->is_default) {
            ChecklistTemplate::query()->where('kind', $t->kind)->where('department_id', $t->department_id)->whereKeyNot($t->id)->update(['is_default' => false]);
        }
    }
}
