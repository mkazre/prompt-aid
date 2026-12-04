<?php

namespace App\Filament\Resources\Crm\Tasks\Pages;

use App\Filament\Pages\Crm\TaskBoardPage;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Tasks\TaskResource;
use App\Filament\Support\CrmWorkUi;
use App\Services\Crm\Crm;
use App\Services\Crm\TaskService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageTasks extends ManageRecords
{
    protected static string $resource = TaskResource::class;

    public function getSubheading(): ?string
    {
        return 'Your tasks first. Start a timer on a task and the time goes onto its project; hourly projects invoice it from the project page.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CrmWorkUi::runningTimerAction(),
            Action::make('board')->label('Board')->icon('heroicon-o-view-columns')->color('gray')->url(fn () => TaskBoardPage::getUrl()),
            Action::make('new')->label('New task')->icon('heroicon-o-plus')->modalWidth('3xl')->visible(fn () => Crm::can('view'))
                ->schema(CrmWorkUi::taskSchema())
                ->action(fn (array $data) => Acc::orHalt(fn () => app(TaskService::class)->save(new \App\Models\Crm\Task, $data, Auth::user()), 'Task added')),
        ];
    }
}
