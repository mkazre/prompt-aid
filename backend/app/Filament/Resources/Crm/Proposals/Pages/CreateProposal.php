<?php

namespace App\Filament\Resources\Crm\Proposals\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Proposals\ProposalResource;
use App\Models\Crm\Proposal;
use App\Services\Crm\ProposalService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateProposal extends CreateRecord
{
    protected static string $resource = ProposalResource::class;

    /** Started from a customer or a lead: fill in who it is addressed to. */
    protected function afterFill(): void
    {
        $who = null;
        if ($id = request()->integer('customer')) {
            $c = \App\Models\Accounting\Contact::query()->find($id);
            $p = $c?->people()->where('is_active', true)->get() ?? collect();
            $person = $p->firstWhere('gets_contracts', true) ?? $p->firstWhere('is_primary', true) ?? $p->first();
            $who = $c ? [$person?->name ?? $c->name, $person?->email ?? $c->email] : null;
        } elseif ($id = request()->integer('lead')) {
            $l = \App\Models\Crm\Lead::query()->find($id);
            $who = $l ? [$l->name, $l->email] : null;
        }
        if ($who) {
            $this->data['to_name'] = $who[0];
            $this->data['to_email'] = $who[1];
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        return Acc::orHalt(fn () => app(ProposalService::class)->save(new Proposal, $data, Auth::user()));
    }

    protected function getRedirectUrl(): string
    {
        return ProposalResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
