<?php

namespace App\Filament\Resources\Accounting\CostCentres\Pages;

use App\Filament\Resources\Accounting\CostCentres\CostCentreResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCostCentres extends ManageRecords
{
    protected static string $resource = CostCentreResource::class;

    public function getSubheading(): ?string
    {
        return 'Tag invoice, bill and journal lines with a department or service line to see profit & loss per cost centre (Accounting reports → P&L by cost centre).';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New cost centre')];
    }
}
