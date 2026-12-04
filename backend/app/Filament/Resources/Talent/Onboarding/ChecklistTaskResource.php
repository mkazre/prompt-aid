<?php

namespace App\Filament\Resources\Talent\Onboarding;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Onboarding\Pages\ManageChecklistTasks;
use App\Filament\Support\TalentActions;
use App\Models\Hr\Checklist;
use App\Models\Hr\ChecklistTask;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Onboarding / offboarding tasks across everyone (HR's to-do list). Reached from Onboarding & offboarding. */
class ChecklistTaskResource extends Resource
{
    protected static ?string $model = ChecklistTask::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-list-bullet';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'task';

    protected static ?string $slug = 'people/onboarding-tasks';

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

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['checklist.employee', 'doneBy'])->whereHas('checklist', fn ($q2) => $q2->where('status', '!=', 'cancelled')))
            ->defaultSort('due_date')
            ->columns(TalentActions::taskColumns())
            ->filters([
                Filter::make('open')->label('Open tasks only')->default()->query(fn (Builder $query) => $query->whereNull('done_at')),
                SelectFilter::make('assignee')->label('Who')->options(Checklist::ASSIGNEES),
                SelectFilter::make('checklist_id')->label('Checklist')->searchable()
                    ->options(fn () => Checklist::query()->with('employee')->orderByDesc('id')->limit(300)->get()->mapWithKeys(fn ($c) => [$c->id => $c->employee?->name.' · '.$c->title])),
                Filter::make('overdue')->label('Overdue')->query(fn (Builder $query) => $query->whereNull('done_at')->whereDate('due_date', '<', now()->toDateString())),
            ])
            ->recordActions(TalentActions::taskActions());
    }

    public static function getPages(): array
    {
        return ['index' => ManageChecklistTasks::route('/')];
    }
}
