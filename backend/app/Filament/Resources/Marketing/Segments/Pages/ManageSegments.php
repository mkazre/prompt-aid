<?php

namespace App\Filament\Resources\Marketing\Segments\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Marketing\Segments\SegmentResource;
use App\Models\Marketing\Segment;
use App\Services\Marketing\Marketing;
use App\Services\Marketing\SegmentService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageSegments extends ManageRecords
{
    protected static string $resource = SegmentResource::class;

    public function getSubheading(): ?string
    {
        return 'A segment is a saved list of who to email. It is worked out again when a campaign starts, so new leads are included and unsubscribes left out.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New segment')->modalWidth('3xl')->visible(fn () => Marketing::can('manage'))
                ->using(fn (array $data) => Acc::orHalt(fn () => app(SegmentService::class)->save(new Segment, $data, Auth::user()))),
        ];
    }
}
