<?php

namespace App\Filament\Resources\Crm\Time;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Time\Pages\ManageTimeEntries;
use App\Filament\Support\CrmWorkUi;
use App\Models\Crm\TimeEntry;
use App\Services\Crm\Crm;
use App\Services\Crm\TimeService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → CRM → Timesheets: time logged on projects, by person and week. */
class TimeEntryResource extends Resource
{
    protected static ?string $model = TimeEntry::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Timesheets';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'crm/time';

    public static function canViewAny(): bool
    {
        return Crm::can('view');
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

    public static function table(Table $table): Table
    {
        $mine = fn (TimeEntry $r) => ! $r->invoice_id && ($r->user_id === Auth::id() || Crm::can('manage'));

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'task', 'project.customer', 'invoice']))
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')->date('D j M Y')->sortable(),
                TextColumn::make('user.name')->label('Who'),
                TextColumn::make('project.name')->label('Project')->wrap()->description(fn (TimeEntry $r) => $r->project?->customer?->name),
                TextColumn::make('task.title')->label('Task')->placeholder('General')->wrap()->description(fn (TimeEntry $r) => $r->note),
                TextColumn::make('minutes')->label('Time')->alignEnd()
                    ->formatStateUsing(fn ($state, TimeEntry $r) => $r->isRunning() ? 'running…' : TimeEntry::format((int) $state))->color(fn (TimeEntry $r) => $r->isRunning() ? 'danger' : null)
                    ->summarize(Summarizer::make()->label('Total')->using(fn ($query) => TimeEntry::format((int) $query->whereNull('started_at')->sum('minutes')))),
                IconColumn::make('is_billable')->label('Billable')->boolean(),
                TextColumn::make('invoice_id')->label('Invoiced')->formatStateUsing(fn ($state, TimeEntry $r) => $r->invoice?->number ?: 'Draft')->placeholder('—')->toggleable(),
            ])
            ->filters([
                Filter::make('mine')->label('My time')->default()->query(fn (Builder $query) => $query->where('user_id', Auth::id())),
                SelectFilter::make('period')->label('Period')->options(['this_week' => 'This week', 'last_week' => 'Last week', 'this_month' => 'This month', 'last_month' => 'Last month'])->default('this_week')
                    ->query(function (Builder $query, array $data) {
                        [$from, $to] = match ($data['value'] ?? null) {
                            'this_week' => [now()->startOfWeek(), now()->endOfWeek()],
                            'last_week' => [now()->subWeek()->startOfWeek(), now()->subWeek()->endOfWeek()],
                            'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
                            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
                            default => [null, null],
                        };

                        return $from ? $query->whereBetween('date', [$from->toDateString(), $to->toDateString()]) : $query;
                    }),
                Filter::make('dates')->schema([DatePicker::make('from')->native(false), DatePicker::make('until')->native(false)])
                    ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $v) => $q->whereDate('date', '>=', $v))->when($data['until'] ?? null, fn ($q, $v) => $q->whereDate('date', '<=', $v))),
                SelectFilter::make('project_id')->label('Project')->options(fn () => CrmWorkUi::projectOptions(false))->searchable(),
                SelectFilter::make('user_id')->label('Who')->options(fn () => Crm::teamOptions()),
                SelectFilter::make('billed')->label('Invoiced')->options(['no' => 'Not yet', 'yes' => 'Invoiced'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) { 'no' => $query->whereNull('invoice_id'), 'yes' => $query->whereNotNull('invoice_id'), default => $query }),
            ])
            ->recordActions([
                Action::make('stop')->label('Stop')->icon('heroicon-o-stop-circle')->color('danger')
                    ->visible(fn (TimeEntry $record) => $record->isRunning() && ($record->user_id === Auth::id() || Crm::can('manage')))
                    ->action(fn (TimeEntry $record) => Acc::orHalt(fn () => app(TimeService::class)->stop($record, Auth::user()), 'Timer stopped')),
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->modalWidth('xl')
                    ->visible(fn (TimeEntry $record) => ! $record->isRunning() && $mine($record))
                    ->fillForm(fn (TimeEntry $record) => ['project_id' => $record->project_id, 'task_id' => $record->task_id, 'date' => $record->date?->toDateString(),
                        'time' => TimeEntry::format($record->minutes), 'note' => $record->note, 'is_billable' => $record->is_billable])
                    ->schema(CrmWorkUi::timeSchema())
                    ->action(fn (TimeEntry $record, array $data) => Acc::orHalt(fn () => app(TimeService::class)->log($data, Auth::user(), $record), 'Saved')),
                Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->visible(fn (TimeEntry $record) => $mine($record))
                    ->action(fn (TimeEntry $record) => Acc::orHalt(fn () => app(TimeService::class)->delete($record, Auth::user()), 'Deleted')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTimeEntries::route('/')];
    }
}
