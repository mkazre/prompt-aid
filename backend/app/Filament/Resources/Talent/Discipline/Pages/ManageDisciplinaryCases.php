<?php

namespace App\Filament\Resources\Talent\Discipline\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Discipline\DisciplinaryCaseResource;
use App\Services\Hr\DisciplineService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageDisciplinaryCases extends ManageRecords
{
    protected static string $resource = DisciplinaryCaseResource::class;

    public function getSubheading(): ?string
    {
        return 'Follow a fair procedure (LRA Schedule 8): investigate, put the charges in writing, give time to prepare, hold a hearing with an impartial chair, then decide. Warnings stay valid for the periods in Payroll settings.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')->label('Open a case')->icon('heroicon-o-plus')->modalWidth('3xl')
                ->schema(fn () => DisciplinaryCaseResource::openForm())
                ->action(fn (array $data) => Acc::orHalt(fn () => app(DisciplineService::class)->open($data, Auth::user()), 'Case opened')),
        ];
    }
}
