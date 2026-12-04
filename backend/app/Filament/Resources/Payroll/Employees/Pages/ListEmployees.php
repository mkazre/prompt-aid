<?php

namespace App\Filament\Resources\Payroll\Employees\Pages;

use App\Filament\Resources\Payroll\Employees\EmployeeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEmployees extends ListRecords
{
    protected static string $resource = EmployeeResource::class;

    public function getSubheading(): ?string
    {
        return 'Everyone on the payroll, paid weekly, fortnightly or monthly. Open a person for their full HR record, pay items, loans, documents and payslips.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New employee')];
    }
}
