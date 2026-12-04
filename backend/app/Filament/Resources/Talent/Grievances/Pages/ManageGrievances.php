<?php

namespace App\Filament\Resources\Talent\Grievances\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Grievances\GrievanceResource;
use App\Filament\Support\TalentActions;
use App\Models\Accounting\Employee;
use App\Services\Hr\DisciplineService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageGrievances extends ManageRecords
{
    protected static string $resource = GrievanceResource::class;

    public function getSubheading(): ?string
    {
        return 'Employees lodge grievances in My workspace → HR matters. Deal with them promptly and record the outcome. A grievance about you is never shown to you.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('capture')->label('Capture a grievance')->icon('heroicon-o-plus')->modalWidth('3xl')
                ->modalDescription('For a grievance received in writing or in person.')
                ->schema(fn () => TalentActions::grievanceForm(true))
                ->action(fn (array $data) => Acc::orHalt(fn () => app(DisciplineService::class)->lodgeGrievance(Employee::query()->findOrFail($data['employee_id']), $data, Auth::user()), 'Grievance recorded')),
        ];
    }
}
