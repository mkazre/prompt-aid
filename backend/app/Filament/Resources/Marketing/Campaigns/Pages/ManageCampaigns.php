<?php

namespace App\Filament\Resources\Marketing\Campaigns\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Marketing\Campaigns\CampaignResource;
use App\Models\Marketing\Campaign;
use App\Models\Setting;
use App\Services\Marketing\CampaignService;
use App\Services\Marketing\Marketing;
use App\Services\Marketing\MarketingMailer;
use App\Services\Sales\Sales;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageCampaigns extends ManageRecords
{
    protected static string $resource = CampaignResource::class;

    public function getSubheading(): ?string
    {
        $s = 'Email campaigns go to a segment and track opens, clicks and unsubscribes. Events, ads and print track cost, leads and won deals for ROI.';
        if (! MarketingMailer::configured()) {
            $s .= ' Email sending is not set up on this server yet, so campaigns can be prepared but not sent.';
        }

        return $s;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('limit')->label('Sending limit')->icon('heroicon-o-adjustments-horizontal')->color('gray')->visible(fn () => Sales::can('setup'))
                ->modalDescription('Most marketing emails sent in any hour (campaigns and sequences together). Ask the hosting company what the mail server allows; cPanel hosting often allows 300–500 an hour.')
                ->fillForm(fn () => ['limit' => Marketing::hourlyLimit()])
                ->schema([TextInput::make('limit')->label('Emails per hour')->numeric()->integer()->minValue(10)->maxValue(5000)->required()])
                ->action(function (array $data) {
                    Setting::set('marketing_hourly_limit', (int) $data['limit']);
                    Notification::make()->success()->title('Up to '.Marketing::hourlyLimit().' emails an hour')->send();
                }),
            CreateAction::make()->label('New campaign')->modalWidth('4xl')->visible(fn () => Marketing::can('manage'))
                ->using(fn (array $data) => Acc::orHalt(fn () => app(CampaignService::class)->save(new Campaign, $data, Auth::user()))),
        ];
    }
}
