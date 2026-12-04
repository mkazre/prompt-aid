<?php

namespace App\Filament\Resources\Payroll\Timesheets\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Timesheets\TimesheetResource;
use App\Models\Accounting\Employee;
use App\Services\Hr\TimesheetService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;

class ManageTimesheets extends ManageRecords
{
    protected static string $resource = TimesheetResource::class;

    public function getSubheading(): ?string
    {
        return 'Approved timesheets go into the payroll: overtime and public holidays worked for everyone; hours / days worked for hourly and daily staff.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')->label('Capture a week')->icon('heroicon-o-plus')
                ->modalDescription('Opens the week for an employee (pre-filled with their normal hours), ready to edit.')
                ->schema([
                    Select::make('employee_id')->label('Employee')->required()->searchable()
                        ->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')),
                    DatePicker::make('week')->label('Any day in the week')->required()->native(false)->default(now()->toDateString()),
                ])
                ->action(function (array $data) {
                    $sheet = Acc::orHalt(fn () => app(TimesheetService::class)->open(Employee::query()->findOrFail($data['employee_id']), $data['week']));
                    \Filament\Notifications\Notification::make()->title($sheet->label().' is ready')->body('Use Edit on the row to enter the hours.')->success()->send();
                }),
        ];
    }
}
