<?php

namespace App\Filament\Resources\Payroll\Employees\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Employees\EmployeeResource;
use App\Models\Accounting\Employee;
use App\Services\Accounting\PayrollService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    public function getSubheading(): ?string
    {
        /** @var Employee $e */
        $e = $this->getRecord();
        $bits = array_filter([$e->employee_number, $e->job_title ?: $e->position?->title, $e->department?->name,
            $e->start_date ? 'since '.$e->start_date->format('j M Y') : null,
            $e->end_date ? ($e->is_active ? 'leaving ' : 'left ').$e->end_date->format('j M Y') : null]);

        return implode(' · ', $bits);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Employee $record */
        $record->salaryChangeReason = $data['salary_change_reason'] ?? null;
        $record->salaryChangeDate = $data['salary_change_date'] ?? null;
        unset($data['salary_change_reason'], $data['salary_change_date']);
        $record->update($data);

        return $record;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $data + ['salary_change_reason' => null, 'salary_change_date' => now()->toDateString()];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('terminate')->label('Terminate')->icon('heroicon-o-arrow-right-start-on-rectangle')->color('danger')
                ->visible(fn () => ! $this->getRecord()->end_date)
                ->modalHeading('Terminate employment')->modalWidth('3xl')
                ->modalDescription('Sets the last working day and the UIF reason. The final pay (with any leave pay-out, notice pay and severance) is calculated in the payroll run for that period; the person comes off the payroll when that run is finalised.')
                ->schema([
                    Grid::make(2)->schema([
                        DatePicker::make('last_day')->label('Last working day')->required()->native(false)->default(now()->toDateString()),
                        Select::make('reason')->label('Reason (UI-19 code)')->options(Employee::TERMINATION_REASONS)->required(),
                        TextInput::make('note')->label('Note')->maxLength(255)->columnSpanFull(),
                    ]),
                    Section::make('Final pay')->schema([Grid::make(2)->schema([
                        TextInput::make('leave_days')->label('Leave days to pay out')->numeric()->minValue(0)->default(0),
                        TextInput::make('notice_pay')->label('Notice pay (instead of working notice)')->numeric()->minValue(0)->prefix('R'),
                        TextInput::make('severance')->label('Severance pay')->numeric()->minValue(0)->prefix('R')
                            ->helperText('Retrenchment: at least one week per completed year of service (BCEA s41)'),
                        TextInput::make('severance_tax')->label('Tax on severance per SARS directive')->numeric()->minValue(0)->prefix('R')
                            ->helperText('Apply for the directive (IRP3(a)) on eFiling before paying'),
                    ])]),
                ])
                ->action(function (array $data) {
                    Acc::orHalt(fn () => app(PayrollService::class)->terminate($this->getRecord(), $data, Auth::user()), 'Termination recorded');
                    $this->refreshFormData(['end_date', 'termination_reason']);
                }),
            ActionGroup::make([
                Action::make('ui19')->label('UI-19 (UIF declaration)')->icon('heroicon-o-printer')
                    ->visible(fn () => (bool) $this->getRecord()->end_date)
                    ->url(fn () => route('payroll.print.ui19', ['employee' => $this->getRecord()->id]), shouldOpenInNewTab: true),
                Action::make('reinstate')->label('Cancel termination / reinstate')->icon('heroicon-o-arrow-uturn-left')->color('warning')
                    ->visible(fn () => (bool) $this->getRecord()->end_date)->requiresConfirmation()
                    ->modalDescription('Clears the last day and puts the person back on the payroll. Termination inputs not yet paid are removed.')
                    ->action(function () {
                        $e = $this->getRecord();
                        $e->inputs()->whereNull('payroll_run_id')->where('notes', 'Termination')->delete();
                        $e->inputs()->whereHas('run', fn ($query) => $query->where('status', 'draft'))->where('notes', 'Termination')->delete();
                        $e->update(['end_date' => null, 'termination_reason' => null, 'termination_note' => null, 'is_active' => true]);
                        \Filament\Notifications\Notification::make()->title('Reinstated')->success()->send();
                    }),
            ])->label('More')->button()->color('gray'),
        ];
    }
}
