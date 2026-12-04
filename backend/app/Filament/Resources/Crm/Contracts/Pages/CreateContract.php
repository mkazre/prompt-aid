<?php

namespace App\Filament\Resources\Crm\Contracts\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Contracts\ContractResource;
use App\Models\Crm\Contract;
use App\Services\Crm\ContractService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateContract extends CreateRecord
{
    protected static string $resource = ContractResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Acc::orHalt(fn () => app(ContractService::class)->save(new Contract, $data, Auth::user()));
    }

    protected function getRedirectUrl(): string
    {
        return ContractResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
