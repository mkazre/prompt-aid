<?php

namespace App\Filament\Resources\Crm\Proposals\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Contracts\ContractResource;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Proposals\ProposalResource;
use App\Models\Crm\ContractType;
use App\Models\Crm\Proposal;
use App\Services\Crm\ContractService;
use App\Services\Crm\Crm;
use App\Services\Crm\CrmMailer;
use App\Services\Crm\ProposalService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class EditProposal extends EditRecord
{
    protected static string $resource = ProposalResource::class;

    public function getTitle(): string
    {
        return 'Proposal '.$this->getRecord()->number;
    }

    public function getSubheading(): string|HtmlString|null
    {
        /** @var Proposal $p */
        $p = $this->getRecord();
        $bits = [e(Proposal::STATUSES[$p->status] ?? $p->status)];
        if ($p->sent_at) {
            $bits[] = 'sent '.e($p->sent_at->format('j M Y H:i'));
        }
        if ($p->viewed_at) {
            $bits[] = 'opened '.e($p->viewed_at->format('j M Y H:i'));
        }
        if ($p->status === 'accepted' && $p->signer_name) {
            $bits[] = 'accepted by <b>'.e($p->signer_name).'</b> on '.e($p->decided_at?->format('j M Y H:i')).($p->signer_ip ? ' (IP '.e($p->signer_ip).')' : '');
        }
        if ($p->status === 'declined') {
            $bits[] = 'declined'.($p->decline_reason ? ': “'.e($p->decline_reason).'”' : '');
        }
        if ($p->estimate) {
            $bits[] = 'quote '.e($p->estimate->number);
        }
        if ($p->invoice) {
            $bits[] = 'invoice '.e($p->invoice->number ?: '(draft)');
        }
        if (! $p->isEditable()) {
            $bits[] = '<i>read-only</i>';
        }

        return new HtmlString(implode(' · ', $bits));
    }

    public function form(Schema $schema): Schema
    {
        return parent::form($schema)->disabled(fn () => ! $this->getRecord()->isEditable() || ! Crm::can('manage'));
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['lines'] = $this->getRecord()->lines()->orderBy('id')->get()
            ->map(fn ($l) => $l->only(['item_id', 'description', 'quantity', 'unit_price', 'discount_percent', 'tax_rate_id', 'account_id']))->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // A proposal made for a lead keeps its lead link after the lead becomes a customer.
        $data['lead_id'] ??= $record->lead_id;

        return Acc::orHalt(fn () => app(ProposalService::class)->save($record, $data, Auth::user()));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->visible(fn () => Crm::can('manage') && $this->getRecord()->isEditable());
    }

    protected function getHeaderActions(): array
    {
        $svc = fn () => app(ProposalService::class);
        $p = fn (): Proposal => $this->getRecord()->refresh();
        $manage = fn () => ProposalResource::mayWork($this->getRecord());

        return [
            Action::make('send')->label(fn () => $this->getRecord()->sent_at ? 'Send again' : 'Send')->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn () => $manage() && in_array($this->getRecord()->status, ['draft', 'sent', 'viewed', 'expired'], true))
                ->modalDescription(fn () => CrmMailer::configured() ? 'We email a link: the customer reads the proposal and accepts (with a signature) or declines it online.'
                    : 'Email is not set up, so nothing is emailed: the proposal is marked as sent and you share the link yourself (copy it from "Customer link").')
                ->schema([
                    TextInput::make('to')->label('Email to')->email()->default(fn () => $this->getRecord()->to_email)->required(fn () => CrmMailer::configured()),
                    Textarea::make('message')->label('Personal message (optional)')->rows(3)->maxLength(2000),
                ])
                ->action(function (array $data) use ($svc, $p) {
                    $sent = Acc::orHalt(fn () => $svc()->send($p(), $data['to'] ?? null, $data['message'] ?? null, Auth::user()));
                    Notification::make()->success()->title($sent ? 'Proposal emailed to '.$data['to'] : 'Marked as sent: share the customer link')->send();
                }),
            Action::make('link')->label('Customer link')->icon('heroicon-o-link')->color('gray')
                ->visible(fn () => $this->getRecord()->status !== 'draft' || ProposalResource::mayWork($this->getRecord()))
                ->modalHeading('Customer link')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalContent(fn () => new HtmlString('<p style="font-size:13px;margin-bottom:8px">Anyone with this link can read the proposal and accept or decline it. '
                    .($this->getRecord()->status === 'draft' ? '<b>It is still a draft: send it first, or the customer sees "not ready yet".</b>' : '').'</p>'
                    .'<input readonly onclick="this.select()" value="'.e($this->getRecord()->publicUrl()).'" style="width:100%;font-size:13px;padding:8px;border:1px solid #d1d5db;border-radius:8px">'
                    .'<p style="margin-top:10px"><a href="'.e($this->getRecord()->publicUrl()).'?preview=1" target="_blank" style="color:#D0211C;font-weight:600">Open the customer page (preview) ↗</a></p>')),
            Action::make('print')->label('Print / PDF')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('crm.print', ['kind' => 'proposal', 'id' => $this->getRecord()->id]), shouldOpenInNewTab: true),
            ActionGroup::make([
                Action::make('accepted')->label('Mark accepted')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn () => $manage() && in_array($this->getRecord()->status, ['draft', 'sent', 'viewed', 'expired', 'declined'], true) && ! $this->getRecord()->estimate_id && ! $this->getRecord()->invoice_id)
                    ->schema([Textarea::make('note')->label('How did they accept? (optional)')->rows(2)->maxLength(255)])
                    ->action(fn (array $data) => Acc::orHalt(fn () => $svc()->setStatus($p(), 'accepted', Auth::user(), $data['note'] ?? null))),
                Action::make('declined')->label('Mark declined')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn () => $manage() && in_array($this->getRecord()->status, ['draft', 'sent', 'viewed', 'expired'], true))
                    ->schema([Textarea::make('note')->label('Reason')->rows(2)->maxLength(255)])
                    ->action(fn (array $data) => Acc::orHalt(fn () => $svc()->setStatus($p(), 'declined', Auth::user(), $data['note'] ?? null))),
                Action::make('quote')->label('Make accounting quote')->icon('heroicon-o-document-duplicate')
                    ->visible(fn () => Crm::can('manage') && Acc::can('post') && ! $this->getRecord()->estimate_id && ! $this->getRecord()->invoice_id && ! in_array($this->getRecord()->status, ['declined', 'void'], true))
                    ->requiresConfirmation()->modalDescription('Creates a quote in Accounting with the same lines and price.')
                    ->action(function () use ($svc, $p) {
                        $e = Acc::orHalt(fn () => $svc()->toQuote($p(), Auth::user()));
                        Notification::make()->success()->title('Quote '.$e->number.' created in Accounting')->send();
                    }),
                Action::make('invoice')->label('Make invoice')->icon('heroicon-o-banknotes')
                    ->visible(fn () => Crm::can('manage') && Acc::can('post') && ! $this->getRecord()->invoice_id && ! $this->getRecord()->estimate_id && $this->getRecord()->status === 'accepted')
                    ->requiresConfirmation()->modalDescription('Creates a DRAFT invoice in Accounting. Check it and approve it there. Every line needs an income account.')
                    ->action(function () use ($svc, $p) {
                        $inv = Acc::orHalt(fn () => $svc()->toInvoice($p(), Auth::user()));
                        Notification::make()->success()->title('Draft invoice created')->body('Approve it in Accounting → Invoices ('.$inv->contact?->name.').')->send();
                    }),
                Action::make('contract')->label('Make contract')->icon('heroicon-o-document-check')
                    ->visible(fn () => Crm::can('manage') && $this->getRecord()->status === 'accepted')
                    ->schema([Select::make('type_id')->label('Contract type')->options(fn () => ContractType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))->required()])
                    ->action(function (array $data) use ($p) {
                        $c = Acc::orHalt(fn () => app(ContractService::class)->fromProposal($p(), (int) $data['type_id'], Auth::user()));
                        $this->redirect(ContractResource::getUrl('edit', ['record' => $c]));
                    }),
                Action::make('project')->label('Make project')->icon('heroicon-o-rectangle-stack')
                    ->visible(fn () => Crm::can('manage') && $this->getRecord()->status === 'accepted' && $this->getRecord()->contact_id
                        && ! \App\Models\Crm\Project::query()->where('proposal_id', $this->getRecord()->id)->exists())
                    ->requiresConfirmation()->modalDescription('Starts a fixed-price project at the proposal price (excl. VAT), so the team can plan tasks and log time.')
                    ->action(function () use ($p) {
                        if ($pr = Acc::orHalt(fn () => app(\App\Services\Crm\ProjectService::class)->fromProposal($p(), Auth::user()))) {
                            $this->redirect(\App\Filament\Resources\Crm\Projects\ProjectResource::getUrl('edit', ['record' => $pr]));
                        }
                    }),
                Action::make('duplicate')->label('Duplicate')->icon('heroicon-o-square-2-stack')->visible(fn () => Crm::can('manage'))
                    ->requiresConfirmation()
                    ->action(function () use ($svc, $p) {
                        $n = Acc::orHalt(fn () => $svc()->duplicate($p(), Auth::user()));
                        $this->redirect(ProposalResource::getUrl('edit', ['record' => $n]));
                    }),
                Action::make('reopen')->label('Back to draft')->icon('heroicon-o-arrow-uturn-left')
                    ->visible(fn () => $manage() && in_array($this->getRecord()->status, ['declined', 'expired', 'void', 'accepted'], true) && ! $this->getRecord()->estimate_id && ! $this->getRecord()->invoice_id)
                    ->requiresConfirmation()->modalDescription('Lets you change it and send it again. An earlier acceptance is cleared.')
                    ->action(fn () => Acc::orHalt(fn () => $svc()->setStatus($p(), 'draft', Auth::user()))),
                Action::make('void')->label('Void')->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn () => $manage() && ! in_array($this->getRecord()->status, ['void', 'accepted'], true) && ! $this->getRecord()->estimate_id && ! $this->getRecord()->invoice_id)
                    ->requiresConfirmation()->modalDescription('The customer link stops working.')
                    ->action(fn () => Acc::orHalt(fn () => $svc()->setStatus($p(), 'void', Auth::user()))),
                Action::make('opportunity')->label('Open opportunity')->icon('heroicon-o-briefcase')
                    ->visible(fn () => $this->getRecord()->opportunity_id && \App\Services\Sales\Sales::can('view'))
                    ->url(fn () => \App\Filament\Resources\Sales\Opportunities\OpportunityResource::getUrl('edit', ['record' => $this->getRecord()->opportunity_id])),
                Action::make('customer')->label('Open customer')->icon('heroicon-o-building-office-2')->visible(fn () => (bool) $this->getRecord()->contact_id)
                    ->url(fn () => CustomerResource::getUrl('edit', ['record' => $this->getRecord()->contact_id])),
                DeleteAction::make(),
            ])->label('More')->button()->color('gray'),
        ];
    }
}
