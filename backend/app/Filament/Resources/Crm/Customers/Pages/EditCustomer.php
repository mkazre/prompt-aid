<?php

namespace App\Filament\Resources\Crm\Customers\Pages;

use App\Filament\Resources\Accounting\Contacts\ContactResource;
use App\Filament\Resources\Crm\Contracts\ContractResource;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Proposals\ProposalResource;
use App\Filament\Support\CrmUi;
use App\Services\Crm\Crm;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\EditRecord;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    public function getSubheading(): ?string
    {
        $c = $this->getRecord();

        return collect([$c->segment ? Crm::SEGMENTS[$c->segment] ?? null : null, $c->city, $c->crm_status ? Crm::CUSTOMER_STATUSES[$c->crm_status] ?? null : null])->filter()->implode(' · ') ?: null;
    }

    protected function getHeaderActions(): array
    {
        return [
            CrmUi::activityAction(fn () => ['customer', $this->getRecord()->id]),
            CrmUi::reminderAction(fn () => ['customer', $this->getRecord()->id]),
            ActionGroup::make([
                Action::make('proposal')->label('New proposal')->icon('heroicon-o-document-text')->visible(fn () => Crm::can('manage'))
                    ->url(fn () => ProposalResource::getUrl('create', ['customer' => $this->getRecord()->id])),
                Action::make('contract')->label('New contract')->icon('heroicon-o-document-check')->visible(fn () => Crm::can('manage'))
                    ->url(fn () => ContractResource::getUrl('create', ['customer' => $this->getRecord()->id])),
                Action::make('statement')->label('Statement')->icon('heroicon-o-printer')
                    ->visible(fn () => \App\Filament\Resources\Accounting\Support\Acc::can('view') && \Illuminate\Support\Facades\Route::has('accounting.print.statement'))
                    ->url(fn () => route('accounting.print.statement', ['contact' => $this->getRecord()->id]), shouldOpenInNewTab: true),
                Action::make('books')->label('Open in Accounting')->icon('heroicon-o-calculator')->visible(fn () => \App\Filament\Resources\Accounting\Support\Acc::can('view'))
                    ->url(fn () => ContactResource::getUrl('index', ['search' => $this->getRecord()->name])),
            ])->label('More')->button()->color('gray'),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->visible(fn () => Crm::can('manage'));
    }
}
