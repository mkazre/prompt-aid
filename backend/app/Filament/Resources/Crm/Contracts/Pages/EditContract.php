<?php

namespace App\Filament\Resources\Crm\Contracts\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Contracts\ContractResource;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Proposals\ProposalResource;
use App\Models\Crm\Contract;
use App\Services\Crm\ContractService;
use App\Services\Crm\Crm;
use App\Services\Crm\CrmMailer;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class EditContract extends EditRecord
{
    protected static string $resource = ContractResource::class;

    public function getTitle(): string
    {
        return 'Contract '.$this->getRecord()->number;
    }

    public function getSubheading(): string|HtmlString|null
    {
        /** @var Contract $c */
        $c = $this->getRecord();
        $bits = [e(Contract::STATES[$c->state()] ?? $c->status), e($c->customer?->name ?? '')];
        if ($c->signed_at) {
            $bits[] = 'signed by <b>'.e($c->signer_name).'</b>'.($c->signer_title ? ' ('.e($c->signer_title).')' : '').' on '.e($c->signed_at->format('j M Y H:i')).($c->signer_ip ? ' from IP '.e($c->signer_ip) : '');
        }
        if ($c->countersigned_at) {
            $bits[] = 'countersigned by '.e($c->countersigner?->name ?? 'staff').' on '.e($c->countersigned_at->format('j M Y'));
        }
        if ($c->status === 'terminated') {
            $bits[] = 'terminated '.e($c->terminated_on?->format('j M Y')).($c->termination_reason ? ': '.e($c->termination_reason) : '');
        }
        if (! $c->isEditable()) {
            $bits[] = '<i>read-only</i>';
        }

        return new HtmlString(implode(' · ', array_filter($bits)));
    }

    public function form(Schema $schema): Schema
    {
        return parent::form($schema)->disabled(fn () => ! $this->getRecord()->isEditable() || ! Crm::can('manage'));
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return Acc::orHalt(fn () => app(ContractService::class)->save($record, $data, Auth::user()));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->visible(fn () => Crm::can('manage') && $this->getRecord()->isEditable());
    }

    protected function getHeaderActions(): array
    {
        $svc = fn () => app(ContractService::class);
        $c = fn (): Contract => $this->getRecord()->refresh();
        $manage = fn () => Crm::can('manage');
        $status = fn () => $this->getRecord()->status;

        return [
            Action::make('send')->label(fn () => $this->getRecord()->sent_at ? 'Send again' : 'Send for signature')->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn () => $manage() && in_array($status(), ['draft', 'sent'], true))
                ->modalDescription(fn () => CrmMailer::configured() ? 'We email a link: the customer reads the contract and signs it online.'
                    : 'Email is not set up, so nothing is emailed: the contract is marked as sent and you share the link yourself (copy it from "Customer link").')
                ->schema([
                    TextInput::make('to')->label('Email to')->email()->required(fn () => CrmMailer::configured())
                        ->default(fn () => $this->getRecord()->signer_email ?: ($this->getRecord()->customer?->people()->where('is_active', true)->where('gets_contracts', true)->value('email') ?? $this->getRecord()->customer?->email)),
                    Textarea::make('message')->label('Personal message (optional)')->rows(3)->maxLength(2000),
                ])
                ->action(function (array $data) use ($svc, $c) {
                    $sent = Acc::orHalt(fn () => $svc()->send($c(), $data['to'] ?? null, $data['message'] ?? null, Auth::user()));
                    Notification::make()->success()->title($sent ? 'Contract emailed to '.$data['to'] : 'Marked as sent: share the customer link')->send();
                }),
            Action::make('countersign')->label('Countersign')->icon('heroicon-o-pencil-square')->color('success')
                ->visible(fn () => $manage() && $status() === 'signed' && ! $this->getRecord()->countersigned_at)
                ->requiresConfirmation()->modalDescription('Records that you signed for Prompt Aid, with your name and today\'s date.')
                ->action(fn () => Acc::orHalt(fn () => $svc()->countersign($c(), Auth::user()))),
            Action::make('link')->label('Customer link')->icon('heroicon-o-link')->color('gray')
                ->modalHeading('Customer link')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalContent(fn () => new HtmlString('<p style="font-size:13px;margin-bottom:8px">Anyone with this link can read the contract'
                    .(in_array($this->getRecord()->status, ['draft', 'sent'], true) ? ' and sign it.' : '.')
                    .($this->getRecord()->status === 'draft' ? ' <b>It is still a draft: send it first, or the customer sees "not ready yet".</b>' : '').'</p>'
                    .'<input readonly onclick="this.select()" value="'.e($this->getRecord()->publicUrl()).'" style="width:100%;font-size:13px;padding:8px;border:1px solid #d1d5db;border-radius:8px">'
                    .'<p style="margin-top:10px"><a href="'.e($this->getRecord()->publicUrl()).'?preview=1" target="_blank" style="color:#D0211C;font-weight:600">Open the customer page (preview) ↗</a></p>')),
            Action::make('print')->label('Print / PDF')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('crm.print', ['kind' => 'contract', 'id' => $this->getRecord()->id]), shouldOpenInNewTab: true),
            ActionGroup::make([
                Action::make('renew')->label('Renew')->icon('heroicon-o-arrow-path')
                    ->visible(fn () => $manage() && $status() === 'signed' && $this->getRecord()->end_date)
                    ->schema([
                        DatePicker::make('new_end_date')->label('New end date')->required()->native(false)
                            ->default(fn () => $this->getRecord()->end_date?->copy()->addYear()->toDateString()),
                        TextInput::make('new_value')->label('New value (optional)')->numeric()->prefix('R')->default(fn () => $this->getRecord()->value),
                        Textarea::make('note')->rows(2)->maxLength(255),
                    ])
                    ->action(fn (array $data) => Acc::orHalt(fn () => $svc()->renew($c(), $data, Auth::user()))),
                Action::make('renewals')->label('Renewal history')->icon('heroicon-o-clock')
                    ->visible(fn () => $this->getRecord()->renewals()->exists())
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn () => new HtmlString('<table style="width:100%;font-size:13px"><tr style="text-align:left;color:#6b7280"><th>When</th><th>End date</th><th>Value</th><th>Note</th></tr>'
                        .$this->getRecord()->renewals->map(fn ($r) => '<tr><td>'.e($r->created_at?->format('j M Y')).'</td><td>'.e($r->old_end_date?->format('j M Y') ?? '—').' → '.e($r->new_end_date?->format('j M Y')).'</td><td>'
                            .e($r->new_value !== null ? Crm::money($r->new_value) : '').'</td><td>'.e($r->note).'</td></tr>')->implode('').'</table>')),
                Action::make('terminate')->label('Terminate')->icon('heroicon-o-stop-circle')->color('danger')
                    ->visible(fn () => $manage() && $status() === 'signed')
                    ->schema([
                        DatePicker::make('date')->label('Ends on')->required()->native(false)->default(now()->toDateString()),
                        Textarea::make('reason')->required()->rows(2)->maxLength(255),
                    ])
                    ->action(fn (array $data) => Acc::orHalt(fn () => $svc()->terminate($c(), $data['date'], $data['reason'], Auth::user()))),
                Action::make('void')->label('Void')->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn () => $manage() && in_array($status(), ['draft', 'sent'], true))
                    ->requiresConfirmation()->modalDescription('The customer link stops working.')
                    ->action(fn () => Acc::orHalt(fn () => $svc()->void($c(), Auth::user()))),
                Action::make('proposal')->label('Open proposal')->icon('heroicon-o-document-text')->visible(fn () => (bool) $this->getRecord()->proposal_id)
                    ->url(fn () => ProposalResource::getUrl('edit', ['record' => $this->getRecord()->proposal_id])),
                Action::make('customer')->label('Open customer')->icon('heroicon-o-building-office-2')
                    ->url(fn () => CustomerResource::getUrl('edit', ['record' => $this->getRecord()->contact_id])),
                DeleteAction::make(),
            ])->label('More')->button()->color('gray'),
        ];
    }
}
