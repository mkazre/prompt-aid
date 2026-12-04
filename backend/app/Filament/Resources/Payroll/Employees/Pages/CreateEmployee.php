<?php

namespace App\Filament\Resources\Payroll\Employees\Pages;

use App\Filament\Resources\Payroll\Employees\EmployeeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        unset($data['salary_change_reason'], $data['salary_change_date']);

        return $data + ['is_active' => true];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
