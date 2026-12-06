<?php

namespace App\Filament\Resources\Sales\Opportunities\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Opportunities\OpportunityResource;
use App\Models\Sales\Opportunity;
use App\Services\Sales\OpportunityService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateOpportunity extends CreateRecord
{
    protected static string $resource = OpportunityResource::class;

    protected static ?string $title = 'New opportunity';

    protected function handleRecordCreation(array $data): Model
    {
        return Acc::orHalt(fn () => app(OpportunityService::class)->save(new Opportunity, $data, Auth::user()));
    }

    protected function getRedirectUrl(): string
    {
        return OpportunityResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
