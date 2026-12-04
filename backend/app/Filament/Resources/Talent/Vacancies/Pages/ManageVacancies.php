<?php

namespace App\Filament\Resources\Talent\Vacancies\Pages;

use App\Filament\Resources\Talent\Vacancies\VacancyResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageVacancies extends ManageRecords
{
    protected static string $resource = VacancyResource::class;

    public function getSubheading(): ?string
    {
        return 'Open, public vacancies appear on the website careers page, where people apply with their CV. Applicants are kept for the retention period in Payroll settings (POPIA), then removed.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('careers')->label('Careers page')->icon('heroicon-o-globe-alt')->color('gray')->url(fn () => route('careers.index'), shouldOpenInNewTab: true),
            CreateAction::make()->label('New vacancy')->modalWidth('5xl')->mutateDataUsing(fn (array $data) => $data + ['created_by' => Auth::id()]),
        ];
    }
}
