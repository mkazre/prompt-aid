<?php

namespace App\Filament\Resources\Crm\Projects\Pages;

use App\Filament\Resources\Crm\Projects\ProjectResource;
use App\Filament\Support\CrmWorkUi;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProjects extends ListRecords
{
    protected static string $resource = ProjectResource::class;

    public function getSubheading(): ?string
    {
        return 'Work for customers: tasks, milestones and time. Hourly projects invoice their time; fixed-price projects invoice by milestone.';
    }

    protected function getHeaderActions(): array
    {
        return [CrmWorkUi::runningTimerAction(), CreateAction::make()->label('New project')];
    }
}
