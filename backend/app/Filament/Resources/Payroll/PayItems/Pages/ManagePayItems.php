<?php

namespace App\Filament\Resources\Payroll\PayItems\Pages;

use App\Filament\Resources\Payroll\PayItems\PayItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePayItems extends ManageRecords
{
    protected static string $resource = PayItemResource::class;

    public function getSubheading(): ?string
    {
        return 'Everything that can appear on a payslip, with its SARS IRP5 code and tax treatment. The standard South African items are set up for you; add your own as needed.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New pay item')->modalWidth('4xl')];
    }
}
