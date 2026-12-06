<?php

namespace App\Filament\Resources\Sales\Setup\Territories\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Setup\Territories\TerritoryResource;
use App\Models\Sales\Territory;
use App\Services\Sales\TerritoryService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageTerritories extends ManageRecords
{
    protected static string $resource = TerritoryResource::class;

    public function getSubheading(): ?string
    {
        return 'Split the country into sales areas. Customers fall into a territory by province, deals follow their customer, and the forecast and targets can be filtered by territory.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assign')->label('Assign customers by province')->icon('heroicon-o-arrow-path')->color('gray')->requiresConfirmation()
                ->modalDescription('Customers with no territory go into the territory that covers their province. Customers already in a territory are not moved.')
                ->action(function () {
                    $n = app(TerritoryService::class)->assignByProvince();
                    Notification::make()->title($n ? $n.' customer(s) assigned' : 'No customers to assign')->success()->send();
                }),
            CreateAction::make()->label('New territory')->modalWidth('3xl')
                ->using(fn (array $data) => Acc::orHalt(fn () => app(TerritoryService::class)->save(new Territory, $data, Auth::user()))),
        ];
    }
}
