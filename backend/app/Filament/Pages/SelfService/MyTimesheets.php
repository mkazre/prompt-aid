<?php

namespace App\Filament\Pages\SelfService;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Support\HrActions;
use App\Models\Hr\Timesheet;
use App\Services\Hr\LeaveService;
use App\Services\Hr\PublicHolidays;
use App\Services\Hr\TimesheetService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

/** My workspace → Timesheets: hours per week, including overtime and public holidays worked. */
class MyTimesheets extends SelfServicePage implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationLabel = 'Timesheets';

    protected static ?string $title = 'My timesheets';

    protected static ?string $slug = 'me/timesheets';

    protected static ?int $navigationSort = -70;

    private const HELP = 'Weeks run Monday to Sunday. Public-holiday hours are paid double; Sunday / 2× is for overtime at double time.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('capture')->label('Capture a week')->icon('heroicon-o-plus')->modalWidth('5xl')
                ->modalDescription(self::HELP)
                ->fillForm(fn () => $this->weekState(now()->toDateString()))
                ->schema(fn () => [
                    Grid::make(3)->schema([
                        DatePicker::make('week')->label('Any day in the week')->required()->native(false)->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                if ($state) {
                                    foreach ($this->weekState($state) as $k => $v) {
                                        $set($k, $v);
                                    }
                                }
                            }),
                        TextInput::make('status_label')->label('Status')->disabled()->dehydrated(false),
                        Hidden::make('sheet_id'),
                    ]),
                    ...self::entryForm(),
                ])
                ->modalSubmitActionLabel('Save')
                ->extraModalFooterActions(fn (Action $action) => [$action->makeModalSubmitAction('saveSubmit', arguments: ['submit' => true])->label('Save & submit')->color('success')])
                ->action(function (array $data, array $arguments) {
                    $sheet = Timesheet::query()->where('employee_id', $this->me()->id)->find($data['sheet_id'] ?? null)
                        ?? Acc::orHalt(fn () => app(TimesheetService::class)->open($this->me(), $data['week']));
                    $this->saveSheet($sheet, $data, (bool) ($arguments['submit'] ?? false));
                }),
        ];
    }

    public static function entryForm(): array
    {
        return [
            Repeater::make('rows')->hiddenLabel()->addable(false)->deletable(false)->reorderable(false)->schema([Grid::make(12)->schema([
                TextInput::make('day')->hiddenLabel()->disabled()->dehydrated(false)->columnSpan(3)
                    ->formatStateUsing(fn (Get $get) => $get('date') ? Carbon::parse($get('date'))->format('D j M').(PublicHolidays::name($get('date')) ? ' · '.PublicHolidays::name($get('date')) : '') : null),
                TextInput::make('normal_hours')->label('Normal')->numeric()->minValue(0)->maxValue(24)->default(0)->columnSpan(2),
                TextInput::make('ot15_hours')->label('OT 1.5×')->numeric()->minValue(0)->maxValue(24)->default(0)->columnSpan(2),
                TextInput::make('ot20_hours')->label('Sunday / 2×')->numeric()->minValue(0)->maxValue(24)->default(0)->columnSpan(2),
                TextInput::make('ph_hours')->label('Public hol.')->numeric()->minValue(0)->maxValue(24)->default(0)->columnSpan(1)
                    ->disabled(fn (Get $get) => ! PublicHolidays::is((string) $get('date'))),
                TextInput::make('note')->hiddenLabel()->placeholder('Note')->maxLength(255)->columnSpan(2),
                Hidden::make('date'),
            ])]),
            Textarea::make('note')->label('Note to your manager (optional)')->rows(2)->maxLength(1000),
        ];
    }

    /** Form state for the week containing $date (opens the sheet, pre-filled with the expected hours). */
    public function weekState(string $date): array
    {
        $sheet = Acc::orHalt(fn () => app(TimesheetService::class)->open($this->me(), $date));

        return ['week' => $sheet->week_start->toDateString(), 'sheet_id' => $sheet->id,
            'status_label' => Timesheet::STATUSES[$sheet->status] ?? $sheet->status] + self::fillFrom($sheet);
    }

    public function saveSheet(Timesheet $sheet, array $data, bool $submit): void
    {
        Acc::orHalt(function () use ($sheet, $data, $submit) {
            $svc = app(TimesheetService::class);
            $sheet = $svc->save($sheet, array_values($data['rows'] ?? []), $data['note'] ?? null);
            if ($submit) {
                $svc->submit($sheet);
            }
        }, $submit ? 'Timesheet submitted' : 'Timesheet saved');
    }

    public static function fillFrom(Timesheet $t): array
    {
        $t->loadMissing('entries');

        return ['note' => $t->note, 'rows' => $t->entries->map(fn ($en) => ['date' => $en->date->toDateString(), 'normal_hours' => $en->normal_hours,
            'ot15_hours' => $en->ot15_hours, 'ot20_hours' => $en->ot20_hours, 'ph_hours' => $en->ph_hours, 'note' => $en->note])->values()->all()];
    }

    public function table(Table $table): Table
    {
        return $table->query(fn () => Timesheet::query()->where('employee_id', $this->me()->id))
            ->defaultSort('week_start', 'desc')
            ->columns(HrActions::timesheetColumns(false))
            ->recordActions([
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->modalWidth('5xl')
                    ->visible(fn (Timesheet $record) => in_array($record->status, ['draft', 'rejected'], true))
                    ->modalHeading(fn (Timesheet $record) => $record->label())
                    ->modalDescription(fn (Timesheet $record) => $record->status === 'rejected' && $record->decision_note ? 'Sent back: '.$record->decision_note : self::HELP)
                    ->fillForm(fn (Timesheet $record) => self::fillFrom($record))
                    ->schema(fn () => self::entryForm())
                    ->modalSubmitActionLabel('Save')
                    ->extraModalFooterActions(fn (Action $action) => [$action->makeModalSubmitAction('saveSubmit', arguments: ['submit' => true])->label('Save & submit')->color('success')])
                    ->action(fn (Timesheet $record, array $data, array $arguments) => $this->saveSheet($record, $data, (bool) ($arguments['submit'] ?? false))),
                Action::make('submit')->label('Submit')->icon('heroicon-o-paper-airplane')->color('success')->requiresConfirmation()
                    ->visible(fn (Timesheet $record) => in_array($record->status, ['draft', 'rejected'], true))
                    ->modalDescription(fn (Timesheet $record) => 'Send '.$record->label().' ('.LeaveService::fmt($record->totalHours()).' hours) to your manager?')
                    ->action(fn (Timesheet $record) => Acc::orHalt(fn () => app(TimesheetService::class)->submit($record), 'Timesheet submitted')),
                ...array_slice(HrActions::timesheetActions(), 0, 1),
            ])
            ->emptyStateHeading('No timesheets yet')->emptyStateDescription('Use "Capture a week" to record your hours and overtime.');
    }
}
