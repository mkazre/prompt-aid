<?php

namespace App\Filament\Resources\Talent\Goals;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Goals\Pages\ManageGoals;
use App\Filament\Support\TalentActions;
use App\Models\Accounting\Employee;
use App\Models\Hr\Goal;
use App\Models\Hr\ReviewCycle;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → People & talent → Goals: everyone's goals / KPIs. */
class GoalResource extends Resource
{
    protected static ?string $model = Goal::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    protected static string|UnitEnum|null $navigationGroup = Acc::TALENT_GROUP;

    protected static ?string $navigationLabel = 'Goals';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'people/goals';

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
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'cycle']))
            ->defaultSort('created_at', 'desc')
            ->columns(TalentActions::goalColumns())
            ->filters([
                SelectFilter::make('employee_id')->label('Employee')->options(fn () => Employee::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('cycle_id')->label('Cycle')->options(fn () => ReviewCycle::query()->orderByDesc('period_end')->pluck('name', 'id')),
                SelectFilter::make('status')->options(Goal::STATUSES)->default('active'),
            ])
            ->recordActions(TalentActions::goalActions());
    }

    public static function getPages(): array
    {
        return ['index' => ManageGoals::route('/')];
    }
}
