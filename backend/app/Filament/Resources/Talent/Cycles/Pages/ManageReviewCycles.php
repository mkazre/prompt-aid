<?php

namespace App\Filament\Resources\Talent\Cycles\Pages;

use App\Filament\Resources\Talent\Cycles\ReviewCycleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageReviewCycles extends ManageRecords
{
    protected static string $resource = ReviewCycleResource::class;

    public function getSubheading(): ?string
    {
        return 'Steps: create a cycle → set goals (People & talent → Goals, or managers in My team) → Launch → employees score themselves → managers review → HR finalises (calibration) → employees acknowledge.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New review cycle')->modalWidth('3xl')->mutateDataUsing(fn (array $data) => $data + ['created_by' => Auth::id(), 'status' => 'draft'])];
    }
}
