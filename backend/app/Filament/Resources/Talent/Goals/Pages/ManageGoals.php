<?php

namespace App\Filament\Resources\Talent\Goals\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Goals\GoalResource;
use App\Filament\Support\TalentActions;
use App\Models\Accounting\Employee;
use App\Services\Hr\PerformanceService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageGoals extends ManageRecords
{
    protected static string $resource = GoalResource::class;

    public function getSubheading(): ?string
    {
        return 'Managers can also set their team\'s goals in My workspace → My team. Goals in a review cycle are scored in that review.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')->label('New goal')->icon('heroicon-o-plus')->modalWidth('3xl')
                ->schema(fn () => TalentActions::goalForm())
                ->action(fn (array $data) => Acc::orHalt(fn () => app(PerformanceService::class)->saveGoal($data, null, Auth::user()), 'Goal saved')),
            Action::make('bulk')->label('Same goal for several people')->icon('heroicon-o-user-group')->color('gray')->modalWidth('3xl')
                ->schema(fn () => [Select::make('employee_ids')->label('People')->multiple()->required()->searchable()
                    ->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')), ...array_map(fn ($c) => $c, TalentActions::goalForm(0))])
                ->action(function (array $data) {
                    Acc::orHalt(function () use ($data) {
                        foreach ($data['employee_ids'] as $id) {
                            app(PerformanceService::class)->saveGoal(['employee_id' => $id] + $data, null, Auth::user());
                        }
                    }, 'Goals saved');
                }),
        ];
    }
}
