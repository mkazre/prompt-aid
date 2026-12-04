<?php

namespace App\Filament\Resources\Crm\Customers\Pages;

use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Services\Crm\ActivityService;
use App\Services\Crm\Crm;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;

    public function getSubheading(): ?string
    {
        return 'Businesses we invoice: practices, pharmacies, corporates, schemes and partners. They are the same customers as in Accounting, so balances and invoices show here too.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New customer')->modalWidth('5xl')
                ->mutateDataUsing(fn (array $data) => $data + ['crm_status' => $data['crm_status'] ?? 'active'])
                ->after(fn (Model $record) => app(ActivityService::class)->log('customer', $record->id, 'system', 'Customer added', null, Auth::user()))
                ->successRedirectUrl(fn (Model $record) => CustomerResource::getUrl('edit', ['record' => $record]))
                ->visible(fn () => Crm::can('manage')),
        ];
    }
}
