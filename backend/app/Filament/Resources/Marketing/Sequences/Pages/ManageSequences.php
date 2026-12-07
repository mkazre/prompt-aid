<?php

namespace App\Filament\Resources\Marketing\Sequences\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Marketing\Sequences\SequenceResource;
use App\Models\Marketing\Sequence;
use App\Services\Marketing\Marketing;
use App\Services\Marketing\SequenceService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageSequences extends ManageRecords
{
    protected static string $resource = SequenceResource::class;

    public function getSubheading(): ?string
    {
        return 'Follow-up emails that go out by themselves until a person takes over. Leads join automatically (new leads that match), from a sign-up form, or when staff add them.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New sequence')->modalWidth('4xl')->visible(fn () => Marketing::can('manage'))
                ->using(fn (array $data) => Acc::orHalt(fn () => app(SequenceService::class)->save(new Sequence, $data, Auth::user()))),
        ];
    }
}
