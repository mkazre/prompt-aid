<?php

namespace App\Filament\Resources\Sales\Setup\CommissionPlans\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Setup\CommissionPlans\CommissionPlanResource;
use App\Models\Sales\CommissionPlan;
use App\Services\Sales\CommissionService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageCommissionPlans extends ManageRecords
{
    protected static string $resource = CommissionPlanResource::class;

    public function getSubheading(): ?string
    {
        return 'Commission is earned when the customer pays the deal\'s invoice (won deals only), at the plan\'s rate for the deal type. Staff are paid with their salary, agents by supplier bill.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New plan')->modalWidth('3xl')
                ->using(fn (array $data) => Acc::orHalt(fn () => app(CommissionService::class)->savePlan(new CommissionPlan, $data, Auth::user()))),
        ];
    }
}
