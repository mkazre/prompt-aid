<?php

namespace App\Filament\Resources\Talent\Courses\Pages;

use App\Filament\Resources\Talent\Courses\CourseResource;
use App\Services\Hr\TalentCatalogue;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCourses extends ManageRecords
{
    protected static string $resource = CourseResource::class;

    public function mount(): void
    {
        parent::mount();
        TalentCatalogue::ensure();
    }

    public function getSubheading(): ?string
    {
        return 'Mandatory courses (for everyone or one department) are tracked in the training compliance matrix. Certificates with a validity period expire and show on the HR dashboard 60 days before.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New course')->modalWidth('4xl')];
    }
}
