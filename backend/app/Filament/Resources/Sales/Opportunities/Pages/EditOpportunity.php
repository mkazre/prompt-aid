<?php

namespace App\Filament\Resources\Sales\Opportunities\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Proposals\ProposalResource;
use App\Filament\Resources\Sales\Opportunities\OpportunityResource;
use App\Filament\Support\CrmUi;
use App\Models\Sales\Approval;
use App\Models\Sales\Opportunity;
use App\Models\Sales\Stage;
use App\Services\Crm\ActivityService;
use App\Services\Crm\Crm;
use App\Services\Sales\OpportunityService;
use App\Services\Sales\Sales;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class EditOpportunity extends EditRecord
{
    protected static string $resource = OpportunityResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->label();
    }

    public function getSubheading(): string|HtmlString|null
    {
        /** @var Opportunity $o */
        $o = $this->getRecord();
        $bits = [];
        $bits[] = match ($o->status) {
            'won' => '<b style="color:#16a34a">Won</b> '.e($o->closed_at?->format('j M Y')),
            'lost' => '<b style="color:#dc2626">Lost</b> '.e($o->closed_at?->format('j M Y')).($o->lost_reason ? ': '.e($o->lost_reason) : ''),
            default => '<b>'.e($o->stage?->name).'</b> for '.$o->daysInStage().' days',
        };
        $bits[] = e($o->customer?->name ?? '');
        $bits[] = e(Crm::money($o->amount)).($o->isOpen() ? ' · weighted '.e(Crm::money($o->weighted())).' ('.$o->probability.'%)' : '');
        if ($o->isOpen()) {
            $bits[] = 'closing '.e($o->close_date?->format('j M Y')).($o->isOverdue() ? ' <b style="color:#dc2626">(past)</b>' : '');
        }
        $bits[] = 'owner '.e($o->owner?->name ?? '—');
        $msg = match ($o->approval_status) {
            'needed' => 'The discount ('.OpportunityResource::pct($o->max_discount).') is above your limit: ask for approval before you quote or close.',
            'pending' => 'Discount approval asked for: waiting for a decision.',
            'rejected' => 'The discount was rejected: bring it down or ask again with a better reason.',
            'approved' => 'Discount approved up to '.OpportunityResource::pct((float) $o->approved_discount).'.',
            default => null,
        };
        $html = implode(' · ', array_filter($bits));
        if ($msg && $o->isOpen()) {
            $color = $o->approval_status === 'approved' ? '#16a34a' : ($o->approval_status === 'rejected' ? '#dc2626' : '#d97706');
            $html .= '<div style="margin-top:6px;font-weight:600;color:'.$color.'">'.e($msg).'</div>';
        }
        if (! Sales::mayEdit($o)) {
            $html .= ' · <i>read-only</i>';
        }

        return new HtmlString($html);
    }

    public function form(Schema $schema): Schema
    {
        return parent::form($schema)->disabled(fn () => ! $this->getRecord()->isOpen() || ! Sales::mayEdit($this->getRecord()));
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['lines'] = $this->getRecord()->lines()->get()
            ->map(fn ($l) => $l->only(['item_id', 'description', 'quantity', 'list_price', 'discount_percent', 'tax_rate_id', 'account_id']))->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return Acc::orHalt(fn () => app(OpportunityService::class)->save($record, $data, Auth::user()));
    }

    protected function afterSave(): void
    {
        // Totals, approval state and subheading come from the service: show them.
        $this->fillForm();
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->visible(fn () => $this->getRecord()->isOpen() && Sales::mayEdit($this->getRecord()));
    }

    protected function getHeaderActions(): array
    {
        $svc = fn () => app(OpportunityService::class);
        $o = fn (): Opportunity => $this->getRecord()->refresh();
        $edit = fn () => Sales::mayEdit($this->getRecord());
        $open = fn () => $edit() && $this->getRecord()->isOpen();
        $blocked = fn () => in_array($this->getRecord()->approval_status, ['needed', 'pending', 'rejected'], true);
        $pending = fn (): ?Approval => $this->getRecord()->approvals()->where('status', 'pending')->first();
        $after = function () {
            $this->getRecord()->refresh();
            $this->fillForm();
        };

        return [
            Action::make('move')->label('Move stage')->icon('heroicon-o-arrow-right-circle')->color('gray')->visible($open)->modalWidth('md')
                ->schema([Select::make('stage_id')->label('Stage')->options(fn () => Stage::openOptions())->default(fn () => $this->getRecord()->stage_id)->required()])
                ->action(function (array $data) use ($svc, $o, $after) {
                    Acc::orHalt(fn () => $svc()->move($o(), (int) $data['stage_id'], Auth::user()), 'Stage changed');
                    $after();
                }),
            Action::make('approval')->label('Ask for approval')->icon('heroicon-o-scale')->color('warning')
                ->visible(fn () => $open() && in_array($this->getRecord()->approval_status, ['needed', 'rejected'], true))
                ->modalDescription(fn () => 'The highest discount is '.OpportunityResource::pct($this->getRecord()->max_discount).'. '
                    .($this->getRecord()->max_discount > Sales::managerLimit() + 0.001 ? 'That is above the manager limit, so a sales admin decides.' : 'A sales manager decides.'))
                ->schema([Textarea::make('reason')->label('Why does the customer need this discount?')->required()->rows(3)->maxLength(500)])
                ->action(function (array $data) use ($svc, $o, $after) {
                    Acc::orHalt(fn () => $svc()->requestApproval($o(), $data['reason'] ?? null, Auth::user()), 'Sent for approval');
                    $after();
                }),
            Action::make('decide')->label('Approve discount')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn () => ($a = $pending()) && OpportunityService::mayDecide($a, Auth::user()))
                ->modalDescription(fn () => ($a = $pending()) ? ($a->requester?->name ?? 'The rep').' asks '.OpportunityResource::pct($a->discount).': “'.$a->reason.'”' : null)
                ->schema([
                    Select::make('decision')->options(['approve' => 'Approve', 'reject' => 'Reject'])->default('approve')->required()->live(),
                    Textarea::make('note')->label(fn (Get $get) => $get('decision') === 'reject' ? 'Why? (the rep sees this)' : 'Note (optional)')
                        ->required(fn (Get $get) => $get('decision') === 'reject')->rows(2)->maxLength(500),
                ])
                ->action(function (array $data) use ($svc, $pending, $after) {
                    Acc::orHalt(fn () => $svc()->decide($pending(), $data['decision'] === 'approve', $data['note'] ?? null, Auth::user()), $data['decision'] === 'approve' ? 'Discount approved' : 'Discount rejected');
                    $after();
                }),
            Action::make('proposal')->label('Make proposal')->icon('heroicon-o-document-text')->color('primary')
                ->visible(fn () => $open() && ! $blocked() && $this->getRecord()->lines()->exists())
                ->requiresConfirmation()->modalDescription('Drafts a CRM proposal with these products and prices, addressed to the customer\'s main contact. You check it and send it from there.')
                ->action(function () use ($svc, $o) {
                    $p = Acc::orHalt(fn () => $svc()->toProposal($o(), Auth::user()));
                    $this->redirect(ProposalResource::getUrl('edit', ['record' => $p]));
                }),
            Action::make('won')->label('Won')->icon('heroicon-o-trophy')->color('success')->visible(fn () => $open() && ! $blocked())
                ->modalDescription(fn () => 'Closes the deal as won at '.Crm::money($this->getRecord()->amount).' (excl. VAT). Save any changes first.')
                ->schema([TextInput::make('note')->label('Note (optional)')->maxLength(255)])
                ->action(function (array $data) use ($svc, $o, $after) {
                    Acc::orHalt(fn () => $svc()->won($o(), Auth::user(), $data['note'] ?? null), 'Deal won');
                    $after();
                }),
            Action::make('lost')->label('Lost')->icon('heroicon-o-x-circle')->color('danger')->visible($open)
                ->schema([
                    Select::make('reason')->options(array_combine(Opportunity::LOST_REASONS, Opportunity::LOST_REASONS) + ['other' => 'Other…'])->required()->live(),
                    TextInput::make('other')->label('Reason')->required()->maxLength(200)->visible(fn (Get $get) => $get('reason') === 'other'),
                ])
                ->action(function (array $data) use ($svc, $o, $after) {
                    Acc::orHalt(fn () => $svc()->lost($o(), $data['reason'] === 'other' ? (string) ($data['other'] ?? '') : $data['reason'], Auth::user()), 'Marked as lost');
                    $after();
                }),
            Action::make('reopen')->label('Reopen')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn () => $edit() && ! $this->getRecord()->isOpen())->requiresConfirmation()
                ->action(function () use ($svc, $o, $after) {
                    Acc::orHalt(fn () => $svc()->reopen($o(), Auth::user()), 'Reopened');
                    $after();
                }),
            ActionGroup::make([
                Action::make('log')->label('Log activity')->icon('heroicon-o-chat-bubble-left-ellipsis')->modalWidth('2xl')->visible($edit)
                    ->schema(CrmUi::activityForm())
                    ->action(fn (array $data) => Acc::orHalt(fn () => app(ActivityService::class)->record('opportunity', $this->getRecord()->id, $data, Auth::user()), 'Activity saved')),
                Action::make('remind')->label('Set reminder')->icon('heroicon-o-bell')->modalWidth('lg')
                    ->schema(CrmUi::reminderForm())
                    ->action(fn (array $data) => Acc::orHalt(fn () => app(ActivityService::class)->remind('opportunity', $this->getRecord()->id, $data, Auth::user()), 'Reminder set')),
                Action::make('customer')->label('Open customer')->icon('heroicon-o-building-office-2')->visible(fn () => Crm::can('view'))
                    ->url(fn () => CustomerResource::getUrl('edit', ['record' => $this->getRecord()->contact_id])),
                DeleteAction::make()->modalDescription('Deletes the opportunity, its products and history. Deals with a proposal can\'t be deleted: mark them lost instead.'),
            ])->label('More')->button()->color('gray'),
        ];
    }
}
