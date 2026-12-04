<?php

namespace App\Filament\Resources\Accounting\Payroll\Pages;

use App\Filament\Resources\Accounting\Payroll\PayrollTaxTableResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePayrollTaxTables extends ManageRecords
{
    protected static string $resource = PayrollTaxTableResource::class;

    public function getSubheading(): ?string
    {
        return 'SARS rates of tax for individuals, rebates, medical credits, UIF and SDL. Add each new tax year (1 March) from the Budget tables — use "Copy for next year" and update the figures.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New tax year')->modalWidth('5xl')];
    }
}
