<?php

namespace App\Filament\Resources\Talent\Reviews\Pages;

use App\Filament\Resources\Talent\Cycles\ReviewCycleResource;
use App\Filament\Resources\Talent\Reviews\ReviewResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageReviews extends ManageRecords
{
    protected static string $resource = ReviewResource::class;

    public function getSubheading(): ?string
    {
        return 'Reviews waiting for "HR calibration" need you: compare ratings across teams, then Finalise. The employee is notified and acknowledges it in My workspace.';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('cycles')->label('Review cycles')->icon('heroicon-o-arrow-path-rounded-square')->color('gray')->url(fn () => ReviewCycleResource::getUrl('index'))];
    }
}
