<?php

namespace App\Filament\Resources\Sales\Agents\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Agents\AgentResource;
use App\Models\Sales\Agent;
use App\Services\Sales\AgentService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageAgents extends ManageRecords
{
    protected static string $resource = AgentResource::class;

    public function getSubheading(): ?string
    {
        return 'Agents refer businesses on the website (Agent portal), follow their referrals and see their commission. Each agent has a supplier account in Accounting for their monthly commission bill.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New agent')->modalWidth('3xl')->visible(fn () => AgentResource::canCreate())
                ->using(fn (array $data) => Acc::orHalt(fn () => app(AgentService::class)->save(new Agent, $data, Auth::user()))),
        ];
    }
}
