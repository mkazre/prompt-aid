<?php

namespace App\Filament\Pages\SelfService;

use App\Filament\Support\TalentActions;
use App\Services\Hr\OnboardingService;
use BackedEnum;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** My workspace → My tasks: onboarding / offboarding tasks for me, and (as a manager) for the people who report to me. */
class MyTasks extends SelfServicePage implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'My tasks';

    protected static ?string $title = 'My tasks';

    protected static ?string $slug = 'me/tasks';

    protected static ?int $navigationSort = -95;

    public static function canAccess(): bool
    {
        return parent::canAccess() && OnboardingService::myTasksQuery(auth()->user())->exists();
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canAccess()) {
            return null;
        }
        $n = OnboardingService::myTasksQuery(auth()->user())->whereNull('done_at')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function table(Table $table): Table
    {
        return $table->query(fn () => OnboardingService::myTasksQuery(auth()->user())->with(['checklist.employee', 'doneBy']))
            ->defaultSort('due_date')
            ->columns(TalentActions::taskColumns())
            ->filters([Filter::make('open')->label('Open tasks only')->default()->query(fn (Builder $query) => $query->whereNull('done_at'))])
            ->recordActions(TalentActions::taskActions())
            ->emptyStateHeading('All done');
    }
}
