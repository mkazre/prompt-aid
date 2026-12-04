<?php

namespace App\Filament\Resources\Payroll\Timesheets;

use App\Filament\Pages\SelfService\MyTimesheets;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Timesheets\Pages\ManageTimesheets;
use App\Filament\Support\HrActions;
use App\Models\Accounting\Employee;
use App\Models\Hr\Timesheet;
use App\Services\Hr\TimesheetService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → Payroll & HR → Timesheets: everyone's weekly hours; capture for staff without a login; approve / reopen. */
class TimesheetResource extends Resource
{
    protected static ?string $model = Timesheet::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_GROUP;

    protected static ?string $navigationLabel = 'Timesheets';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'payroll/timesheets';

    public static function canViewAny(): bool
    {
        return Acc::can('hr');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }
        $n = Timesheet::query()->where('status', 'submitted')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('employee'))
            ->defaultSort('week_start', 'desc')
            ->columns(HrActions::timesheetColumns())
            ->filters([
                SelectFilter::make('status')->options(Timesheet::STATUSES),
                SelectFilter::make('employee_id')->label('Employee')->options(fn () => Employee::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->modalWidth('5xl')
                    ->visible(fn (Timesheet $record) => in_array($record->status, ['draft', 'rejected'], true))
                    ->modalHeading(fn (Timesheet $record) => $record->employee?->name.' · '.$record->label())
                    ->fillForm(fn (Timesheet $record) => MyTimesheets::fillFrom($record))
                    ->schema(fn () => MyTimesheets::entryForm())
                    ->modalSubmitActionLabel('Save')
                    ->extraModalFooterActions(fn (Action $action) => [$action->makeModalSubmitAction('saveSubmit', arguments: ['submit' => true])->label('Save & submit')->color('success')])
                    ->action(function (Timesheet $record, array $data, array $arguments) {
                        Acc::orHalt(function () use ($record, $data, $arguments) {
                            $svc = app(TimesheetService::class);
                            $sheet = $svc->save($record, array_values($data['rows'] ?? []), $data['note'] ?? null);
                            if ($arguments['submit'] ?? false) {
                                $svc->submit($sheet);
                            }
                        }, ($arguments['submit'] ?? false) ? 'Timesheet submitted' : 'Timesheet saved');
                    }),
                ...HrActions::timesheetActions(hr: true),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTimesheets::route('/')];
    }
}
