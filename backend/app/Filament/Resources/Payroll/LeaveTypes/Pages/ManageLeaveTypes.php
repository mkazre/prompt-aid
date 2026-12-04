<?php

namespace App\Filament\Resources\Payroll\LeaveTypes\Pages;

use App\Filament\Resources\Payroll\LeaveTypes\LeaveTypeResource;
use App\Services\Hr\LeaveTypeCatalogue;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLeaveTypes extends ManageRecords
{
    protected static string $resource = LeaveTypeResource::class;

    public function mount(): void
    {
        parent::mount();
        LeaveTypeCatalogue::ensure();
    }

    public function getSubheading(): ?string
    {
        return 'Set up for the Basic Conditions of Employment Act minimums. Leave cycles start on each person\'s start date. You can give more than the minimum, never less.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New leave type')->modalWidth('4xl')];
    }
}
