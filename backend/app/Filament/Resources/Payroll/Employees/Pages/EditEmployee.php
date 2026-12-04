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
                        DatePicker::make('last_day')->label('Last working day')->required()->native(false)->default(now()->toDateString())->live()
                            ->afterStateUpdated(fn ($state, \Filament\Schemas\Components\Utilities\Set $set) => $state ? $set('leave_days', app(\App\Services\Hr\LeaveService::class)->payoutDays($this->getRecord(), $state)) : null),
                        Select::make('reason')->label('Reason (UI-19 code)')->options(Employee::TERMINATION_REASONS)->required(),
                        TextInput::make('note')->label('Note')->maxLength(255)->columnSpanFull(),
                    ]),
                    Section::make('Final pay')->schema([Grid::make(2)->schema([
                        TextInput::make('leave_days')->label('Leave days to pay out')->numeric()->minValue(0)
                            ->default(fn () => app(\App\Services\Hr\LeaveService::class)->payoutDays($this->getRecord(), now()))
                            ->helperText('Filled in from the annual leave balance on the last day. Paid-out days come off the balance.'),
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
            Action::make('selfService')->label(fn () => $this->getRecord()->user_id ? 'Self-service: on' : 'Give self-service access')
                ->icon('heroicon-o-key')->color(fn () => $this->getRecord()->user_id ? 'success' : 'gray')
                ->modalHeading(fn () => $this->getRecord()->user_id ? 'Self-service login' : 'Give self-service access')
                ->modalDescription(fn () => $this->getRecord()->user_id
                    ? $this->getRecord()->name.' signs in to /staff as '.$this->getRecord()->user?->email.' and sees My workspace (payslips, leave, timesheets, claims).'
                    : 'Signs in at /staff with this email. If someone on Prompt Aid already uses it (e.g. an admin), that login is linked — they keep their password and access, and get My workspace. Otherwise a new staff login is created with a temporary password (emailed to them when email is set up).')
                ->schema(fn () => $this->getRecord()->user_id ? [] : [TextInput::make('email')->label('Sign-in email')->email()->required()
                    ->default(fn () => $this->getRecord()->email ?: $this->getRecord()->personal_email)])
                ->modalSubmitActionLabel(fn () => $this->getRecord()->user_id ? 'Remove access' : 'Give access')
                ->modalSubmitAction(fn ($action) => $this->getRecord()->user_id ? $action->color('danger') : $action)
                ->action(function (array $data) {
                    $e = $this->getRecord();
                    if ($e->user_id) {
                        $e->update(['user_id' => null]);
                        \Filament\Notifications\Notification::make()->title('Self-service access removed')->body('The login itself was not deleted; manage it under Users.')->success()->send();

                        return;
                    }
                    $r = Acc::orHalt(fn () => \App\Services\Hr\EssAccess::provision($e, $data['email'] ?? null));
                    $n = \Filament\Notifications\Notification::make()->success()->persistent();
                    if ($r['created']) {
                        $n->title('Staff login created for '.$e->name)->body('Email: '.$r['user']->email.' · Temporary password: '.$r['password'].' · '
                            .($r['emailed'] ? 'The login details were emailed to them.' : 'Email isn\'t set up, so give them these details yourself.').' They should change the password after signing in.');
                    } else {
                        $n->title('Linked to '.$r['user']->email)->body('They sign in with their existing password and now also see My workspace.');
                    }
                    $n->send();
                    $this->refreshFormData(['user_id']);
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
                        $e->leaveAdjustments()->where('kind', 'payout')->where('reason', 'Paid out on termination')->delete();
                        $e->update(['end_date' => null, 'termination_reason' => null, 'termination_note' => null, 'is_active' => true]);
                        \Filament\Notifications\Notification::make()->title('Reinstated')->success()->send();
                    }),
            ])->label('More')->button()->color('gray'),
        ];
    }
}
