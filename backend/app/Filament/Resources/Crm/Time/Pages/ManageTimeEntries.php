<?php

namespace App\Filament\Resources\Crm\Time\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Time\TimeEntryResource;
use App\Filament\Support\CrmWorkUi;
use App\Services\Crm\TimeService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageTimeEntries extends ManageRecords
{
    protected static string $resource = TimeEntryResource::class;

    protected static ?string $title = 'Timesheets';

    public function getSubheading(): ?string
    {
        return 'Type time in as 1:30, 1.5 or 90m, or use the timer on a task. Invoiced time is locked.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CrmWorkUi::runningTimerAction(),
            Action::make('log')->label('Log time')->icon('heroicon-o-plus')->modalWidth('xl')
                ->schema(CrmWorkUi::timeSchema())
                ->action(fn (array $data) => Acc::orHalt(fn () => app(TimeService::class)->log($data, Auth::user()), 'Time logged')),
            Action::make('timer')->label('Start timer')->icon('heroicon-o-play')->color('gray')->modalWidth('lg')
                ->schema(CrmWorkUi::timerSchema())
                ->action(fn (array $data) => Acc::orHalt(fn () => app(TimeService::class)->start($data, Auth::user()), 'Timer started')),
        ];
    }
}
