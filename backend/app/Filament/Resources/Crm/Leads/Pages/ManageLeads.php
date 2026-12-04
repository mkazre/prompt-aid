<?php

namespace App\Filament\Resources\Crm\Leads\Pages;

use App\Filament\Pages\Crm\LeadBoardPage;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Services\Crm\Crm;
use App\Services\Crm\LeadService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageLeads extends ManageRecords
{
    protected static string $resource = LeadResource::class;

    public function getSubheading(): ?string
    {
        return 'Practices, pharmacies, corporates and schemes we want to win. Provider applications from the website arrive here automatically.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('board')->label('Board')->icon('heroicon-o-view-columns')->color('gray')->url(fn () => LeadBoardPage::getUrl()),
            Action::make('new')->label('New lead')->icon('heroicon-o-plus')->modalWidth('3xl')->visible(fn () => Crm::can('manage'))
                ->schema(fn () => LeadResource::leadForm())
                ->action(fn (array $data) => Acc::orHalt(fn () => app(LeadService::class)->create($data, Auth::user()), 'Lead added')),
        ];
    }
}
