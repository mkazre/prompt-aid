<?php

namespace App\Filament\Resources\Crm\Tasks;

use App\Filament\Resources\Crm\Tasks\Pages\ManageTasks;
use App\Filament\Support\CrmWorkUi;
use App\Models\Crm\Task;
use App\Models\Crm\TimeEntry;
use App\Services\Crm\Crm;
use App\Services\Crm\DepartmentService;
use App\Services\Crm\TaskService;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → CRM → Tasks: everyone's work, with "My tasks" first. */
class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Tasks';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'crm/tasks';

    public static function canViewAny(): bool
    {
        return Crm::can('view');
    }

    public static function canCreate(): bool
    {
        return Crm::can('view');
    }

    public static function canEdit(Model $record): bool
    {
        return false; // edited in a modal (row action)
    }

    public static function canDelete(Model $record): bool
    {
        return (Crm::can('manage') || $record->created_by === Auth::id()) && ! $record->timeEntries()->exists();
    }

    public static function getNavigationBadge(): ?string
    {
        if (! Crm::ready() || ! Auth::id()) {
            return null;
        }
        $n = Task::query()->open()->where('assignee_id', Auth::id())->whereNotNull('due_date')->whereDate('due_date', '<=', now()->toDateString())->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'My tasks due today or overdue';
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['project.customer', 'customer', 'assignee', 'department'])
            ->withSum(['timeEntries as logged' => fn ($q) => $q->whereNull('started_at')], 'minutes'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("CASE WHEN status = 'done' THEN 1 ELSE 0 END")->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('title')->label('Task')->weight('bold')->wrap()->searchable()->description(fn (Task $r) => $r->context()),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Task::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['todo' => 'gray', 'in_progress' => 'info', 'review' => 'warning', 'done' => 'success'][$state] ?? 'gray'),
                TextColumn::make('priority')->badge()->formatStateUsing(fn ($state) => Task::PRIORITIES[$state] ?? $state)->color(fn ($state) => Task::PRIORITY_COLORS[$state] ?? 'gray')->toggleable(),
                TextColumn::make('escalation_status')->label('Escalation')->badge()->placeholder('—')
                    ->formatStateUsing(fn ($state, Task $r) => $state === 'open' ? 'Escalated · '.(Task::ESCALATION_KINDS[$r->escalation_kind] ?? '') : 'Resolved')
                    ->color(fn ($state) => $state === 'open' ? 'danger' : 'success')
                    ->tooltip(fn (Task $r) => $r->escalation_status === 'open' ? $r->escalation_reason : $r->escalation_response)
                    ->visible(fn () => DepartmentService::ready())->toggleable(),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('Nobody'),
                TextColumn::make('due_date')->label('Due')->date('j M Y')->sortable()->placeholder('—')
                    ->color(fn (Task $r) => $r->isOverdue() ? 'danger' : ($r->due_date?->isToday() && ! $r->isDone() ? 'warning' : null))
                    ->description(fn (Task $r) => $r->isOverdue() ? 'Overdue' : null),
                TextColumn::make('logged')->label('Time')->formatStateUsing(fn ($state, Task $r) => TimeEntry::format((int) $state).($r->estimate_hours ? ' / '.rtrim(rtrim(number_format($r->estimate_hours, 2), '0'), '.').'h' : ''))
                    ->placeholder('—')->alignEnd()->toggleable(),
            ])
            ->filters([
                Filter::make('mine')->label('My tasks')->default()->query(fn (Builder $query) => $query->where('assignee_id', Auth::id())),
                SelectFilter::make('state')->label('Show')->options(['open' => 'Open', 'done' => 'Done', 'overdue' => 'Overdue'])->default('open')
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'open' => $query->open(),
                        'done' => $query->where('status', 'done'),
                        'overdue' => $query->open()->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString()),
                        default => $query,
                    }),
                SelectFilter::make('status')->options(Task::STATUSES),
                SelectFilter::make('project_id')->label('Project')->options(fn () => CrmWorkUi::projectOptions(false))->searchable(),
                SelectFilter::make('assignee_id')->label('Assigned to')->options(fn () => Crm::teamOptions()),
                SelectFilter::make('priority')->options(Task::PRIORITIES),
                Filter::make('escalated')->label('Escalated (waiting for management)')->query(fn (Builder $query) => $query->where('escalation_status', 'open'))
                    ->visible(fn () => DepartmentService::ready()),
                SelectFilter::make('department_id')->label('Department')->options(fn () => \App\Models\Crm\Department::options(false))
                    ->visible(fn () => DepartmentService::ready()),
            ])
            ->recordActions(CrmWorkUi::taskRowActions())
            ->toolbarActions([BulkActionGroup::make([
                BulkAction::make('assign')->label('Assign to…')->icon('heroicon-o-user')->visible(fn () => Crm::can('manage'))
                    ->schema([Select::make('assignee_id')->label('Assign to')->options(fn () => Crm::teamOptions())->required()])
                    ->action(function (Collection $records, array $data) {
                        foreach ($records as $t) {
                            \App\Filament\Resources\Accounting\Support\Acc::orHalt(fn () => app(TaskService::class)->save($t, CrmWorkUi::taskFill($t) + ['assignee_id' => $data['assignee_id']], Auth::user()));
                        }
                    }),
                BulkAction::make('done')->label('Mark done')->icon('heroicon-o-check-circle')
                    ->action(function (Collection $records) {
                        foreach ($records as $t) {
                            \App\Filament\Resources\Accounting\Support\Acc::orHalt(fn () => app(TaskService::class)->move($t, 'done', null, Auth::user()));
                        }
                    }),
            ])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTasks::route('/')];
    }
}
