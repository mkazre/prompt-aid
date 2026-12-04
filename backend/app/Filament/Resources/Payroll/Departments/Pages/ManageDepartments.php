<?php

namespace App\Filament\Resources\Payroll\Departments\Pages;

use App\Filament\Resources\Payroll\Departments\DepartmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDepartments extends ManageRecords
{
    protected static string $resource = DepartmentResource::class;

    public function getSubheading(): ?string
    {
        return 'Departments group your people for reporting, approvals and costing. Link a department to a cost centre to split the payroll journal.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New department')->modalWidth('4xl')];
    }
}
