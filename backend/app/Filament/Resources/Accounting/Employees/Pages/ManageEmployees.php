<?php

namespace App\Filament\Resources\Accounting\Employees\Pages;

use App\Filament\Resources\Accounting\Employees\EmployeeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageEmployees extends ManageRecords
{
    protected static string $resource = EmployeeResource::class;

    public function getSubheading(): ?string
    {
        return 'Prompt Aid employees on the payroll. ID, tax and bank numbers are encrypted. Independent contractors (doctors, drivers) are paid through provider payouts, not payroll.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New employee')->modalWidth('5xl')];
    }
}
