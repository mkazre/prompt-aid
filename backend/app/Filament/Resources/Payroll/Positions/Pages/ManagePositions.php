<?php

namespace App\Filament\Resources\Payroll\Positions\Pages;

use App\Filament\Resources\Payroll\Positions\PositionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePositions extends ManageRecords
{
    protected static string $resource = PositionResource::class;

    public function getSubheading(): ?string
    {
        return 'Job titles with their Employment Equity occupational level (used for the EEA2 / EEA4 and Workplace Skills Plan reports), grade and salary band.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New position')->modalWidth('4xl')];
    }
}
