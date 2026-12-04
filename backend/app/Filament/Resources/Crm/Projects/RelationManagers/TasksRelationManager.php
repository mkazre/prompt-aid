<?php

namespace App\Filament\Resources\Crm\Projects\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Support\CrmWorkUi;
use App\Models\Crm\Task;
use App\Models\Crm\TimeEntry;
use App\Services\Crm\Crm;
use App\Services\Crm\TaskService;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $title = 'Tasks';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $n = $ownerRecord->tasks()->open()->count();

        return $n ? (string) $n : null;
    }

    public function table(Table $table): Table
    {
        $p = $this->getOwnerRecord();

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['assignee', 'milestone'])->withSum(['timeEntries as logged' => fn ($q) => $q->whereNull('started_at')], 'minutes'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("CASE WHEN status = 'done' THEN 1 ELSE 0 END")->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('id'))
            ->columns([
                TextColumn::make('title')->label('Task')->weight('bold')->wrap()->searchable()->description(fn (Task $r) => $r->milestone?->name),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Task::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['todo' => 'gray', 'in_progress' => 'info', 'review' => 'warning', 'done' => 'success'][$state] ?? 'gray'),
                TextColumn::make('priority')->badge()->formatStateUsing(fn ($state) => Task::PRIORITIES[$state] ?? $state)->color(fn ($state) => Task::PRIORITY_COLORS[$state] ?? 'gray'),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('Nobody'),
                TextColumn::make('due_date')->label('Due')->date('j M')->placeholder('—')->color(fn (Task $r) => $r->isOverdue() ? 'danger' : null),
                TextColumn::make('logged')->label('Time')->formatStateUsing(fn ($state, Task $r) => TimeEntry::format((int) $state).($r->estimate_hours ? ' / '.rtrim(rtrim(number_format($r->estimate_hours, 2), '0'), '.').'h' : ''))->placeholder('—')->alignEnd(),
            ])
            ->filters([SelectFilter::make('state')->label('Show')->options(['open' => 'Open', 'done' => 'Done'])->default('open')
                ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) { 'open' => $query->open(), 'done' => $query->where('status', 'done'), default => $query })])
            ->headerActions([
                Action::make('newTask')->label('New task')->icon('heroicon-o-plus')->modalWidth('3xl')
                    ->visible(fn () => $p->isOpen() && (Crm::can('manage') || $p->isTeamMember(Auth::user())))
                    ->schema(CrmWorkUi::taskSchema($p))
                    ->action(fn (array $data) => Acc::orHalt(fn () => app(TaskService::class)->save(new Task, $data + ['project_id' => $p->id], Auth::user()), 'Task added')),
            ])
            ->recordActions(CrmWorkUi::taskRowActions($p));
    }
}
