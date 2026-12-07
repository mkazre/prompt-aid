<?php

namespace App\Filament\Resources\Crm\Leads;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Leads\Pages\ManageLeads;
use App\Filament\Resources\Crm\Proposals\ProposalResource;
use App\Filament\Support\CrmUi;
use App\Models\Accounting\Contact;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadSource;
use App\Models\Crm\LeadStatus;
use App\Services\Crm\Crm;
use App\Services\Crm\LeadService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Staff → CRM → Leads: businesses we want to win. */
class LeadResource extends Resource
{
    protected static ?string $model = Lead::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-funnel';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Leads';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'crm/leads';

    public static function canViewAny(): bool
    {
        return Crm::can('view');
    }

    public static function canCreate(): bool
    {
        return false; // the "New lead" action checks for duplicates first
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return Crm::can('manage') && ! $record->contact_id && ! $record->proposals()->exists();
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }
        $n = Lead::query()->open()->where('assigned_to', Auth::id())->whereNull('last_contacted_at')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Your leads not contacted yet';
    }

    public static function leadForm(array $exceptDuplicateOf = []): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('company')->label('Business name')->maxLength(255)->live(onBlur: true)->placeholder('e.g. Sunninghill Family Practice'),
            Select::make('segment')->label('Type of business')->options(Crm::SEGMENTS),
            TextInput::make('name')->label('Contact person')->required()->maxLength(255),
            TextInput::make('title')->label('Their role')->maxLength(80)->placeholder('Practice manager, owner, HR director…'),
            TextInput::make('email')->email()->maxLength(255)->live(onBlur: true),
            TextInput::make('phone')->tel()->maxLength(40)->live(onBlur: true),
            Placeholder::make('dupes')->hiddenLabel()->columnSpanFull()
                ->visible(fn (Get $get) => (bool) app(LeadService::class)->duplicates(['email' => $get('email'), 'phone' => $get('phone'), 'company' => $get('company')], $exceptDuplicateOf[0] ?? null))
                ->content(fn (Get $get) => new HtmlString('<div style="border:1px solid rgba(217,119,6,.45);background:rgba(242,194,0,.10);border-radius:10px;padding:8px 12px;font-size:13px"><b>Possible duplicate:</b> '
                    .e(implode(' · ', app(LeadService::class)->duplicates(['email' => $get('email'), 'phone' => $get('phone'), 'company' => $get('company')], $exceptDuplicateOf[0] ?? null))).'</div>')),
            TextInput::make('website')->maxLength(255),
            TextInput::make('value')->label('Estimated value')->numeric()->minValue(0)->prefix('R')->helperText('Monthly or once-off deal value, for the pipeline total.'),
            TextInput::make('city')->maxLength(80),
            Select::make('province')->options(Crm::PROVINCES),
            Select::make('status_id')->label('Stage')->options(fn () => LeadStatus::options())->default(fn () => LeadStatus::firstId())->required(),
            Select::make('source_id')->label('Source')->options(fn () => LeadSource::options())->searchable(),
            Select::make('campaign_id')->label('Campaign')->options(fn () => \App\Models\Marketing\Campaign::options())->searchable()->placeholder('None')
                ->visible(fn () => \App\Services\Marketing\Marketing::ready())->helperText('The marketing campaign that brought them in (for ROI).'),
            Select::make('assigned_to')->label('Assigned to')->options(fn () => Crm::staffOptions())->default(fn () => Auth::id())->searchable(),
            Select::make('department_id')->label('Department')->options(fn () => \App\Models\Crm\Department::options())->placeholder('From the type of business')
                ->visible(fn () => \App\Services\Crm\DepartmentService::ready())->helperText('Leave empty and it goes to the department for its type of business.'),
            Textarea::make('description')->label('Notes')->rows(3)->maxLength(5000)->columnSpanFull(),
        ])];
    }

    public static function table(Table $table): Table
    {
        $svc = fn () => app(LeadService::class);

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['status', 'source', 'assignee']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reference')->label('Ref.')->searchable()->toggleable(),
                TextColumn::make('company')->label('Lead')->weight('bold')->searchable(['company', 'name', 'email', 'phone'])->sortable()
                    ->formatStateUsing(fn ($state, Lead $r) => $r->company ?: $r->name)
                    ->description(fn (Lead $r) => collect([$r->company ? $r->name : null, $r->title, $r->segment ? Crm::SEGMENTS[$r->segment] : null])->filter()->implode(' · ')),
                TextColumn::make('status_id')->label('Stage')->html()
                    ->formatStateUsing(fn ($state, Lead $r) => CrmUi::badge($r->stateLabel(), $r->contact_id ? '#1F7A4C' : ($r->is_lost || $r->is_junk ? '#6b7280' : ($r->status?->color ?? '#6b7280'))))
                    ->description(fn (Lead $r) => $r->is_lost ? $r->lost_reason : null),
                TextColumn::make('value')->label('Value')->formatStateUsing(fn ($state) => $state ? Crm::money($state) : '—')->alignEnd()->sortable(),
                TextColumn::make('source.name')->label('Source')->placeholder('—')->toggleable(),
                TextColumn::make('assignee.name')->label('Owner')->placeholder('Unassigned')->toggleable(),
                TextColumn::make('department.name')->label('Department')->placeholder('—')->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn () => \App\Services\Crm\DepartmentService::ready()),
                TextColumn::make('last_contacted_at')->label('Last contact')->since()->placeholder('Not yet')->sortable()
                    ->color(fn (Lead $r) => $r->isOpen() && (! $r->last_contacted_at || $r->last_contacted_at->lt(now()->subDays(14))) ? 'warning' : null),
                TextColumn::make('created_at')->label('Added')->date('j M Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('state')->label('Show')->options(['open' => 'Open', 'won' => 'Won', 'lost' => 'Lost', 'junk' => 'Junk'])->default('open')
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'open' => $query->open(), 'won' => $query->whereNotNull('contact_id'), 'lost' => $query->where('is_lost', true), 'junk' => $query->where('is_junk', true), default => $query,
                    }),
                SelectFilter::make('status_id')->label('Stage')->options(fn () => LeadStatus::options()),
                SelectFilter::make('source_id')->label('Source')->options(fn () => LeadSource::options()),
                SelectFilter::make('segment')->label('Type of business')->options(Crm::SEGMENTS),
                SelectFilter::make('assigned_to')->label('Owner')->options(fn () => Crm::staffOptions()),
                SelectFilter::make('department_id')->label('Department')->options(fn () => \App\Models\Crm\Department::options(false))
                    ->visible(fn () => \App\Services\Crm\DepartmentService::ready()),
                Filter::make('mine')->label('My leads')->query(fn (Builder $query) => $query->where('assigned_to', Auth::id())),
                Filter::make('stale')->label('Not contacted in 14 days')->query(fn (Builder $query) => $query->open()
                    ->where(fn ($q2) => $q2->whereNull('last_contacted_at')->orWhere('last_contacted_at', '<', now()->subDays(14)))),
            ])
            ->recordActions([
                Action::make('view')->label('Open')->icon('heroicon-o-eye')->color('gray')->modalWidth('4xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalHeading(fn (Lead $record) => $record->label())
                    ->modalContent(fn (Lead $record) => self::detail($record)),
                CrmUi::activityAction(fn (?Model $record) => ['lead', $record->id]),
                ActionGroup::make([
                    Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->modalWidth('3xl')->visible(fn () => Crm::can('manage'))
                        ->fillForm(fn (Lead $record) => $record->only(LeadService::FIELDS))
                        ->schema(fn (Lead $record) => self::leadForm([$record->id]))
                        ->action(fn (Lead $record, array $data) => Acc::orHalt(fn () => $svc()->update($record, $data, Auth::user()), 'Saved')),
                    CrmUi::reminderAction(fn (?Model $record) => ['lead', $record->id]),
                    Action::make('sequence')->label('Start email sequence')->icon('heroicon-o-queue-list')
                        ->visible(fn (Lead $record) => \App\Services\Marketing\Marketing::can('manage') && $record->isOpen())
                        ->modalDescription(fn (Lead $record) => ($why = \App\Services\Marketing\SequenceService::blocker($record)) ? 'This lead '.$why.', so it can\'t get a sequence.' : 'Automatic follow-up emails until someone logs a call, meeting, email or visit with them.')
                        ->schema([Select::make('sequence_id')->label('Sequence')->options(fn () => \App\Models\Marketing\Sequence::options())->required()])
                        ->action(fn (Lead $record, array $data) => Acc::orHalt(fn () => app(\App\Services\Marketing\SequenceService::class)->enroll(\App\Models\Marketing\Sequence::query()->findOrFail($data['sequence_id']), $record, Auth::user()), 'Sequence started')),
                    Action::make('proposal')->label('New proposal')->icon('heroicon-o-document-text')->visible(fn (Lead $record) => Crm::can('manage') && $record->isOpen())
                        ->url(fn (Lead $record) => ProposalResource::getUrl('create', ['lead' => $record->id])),
                    Action::make('won')->label('Won: make customer')->icon('heroicon-o-trophy')->color('success')->modalWidth('2xl')
                        ->visible(fn (Lead $record) => Crm::can('manage') && $record->isOpen())
                        ->modalDescription('Creates the customer (or links an existing one), with this person as the main contact. Their timeline, reminders and proposals move across.')
                        ->fillForm(fn (Lead $record) => ['company' => $record->company ?: $record->name, 'email' => $record->email,
                            'existing_contact_id' => Contact::query()->whereIn('type', ['customer', 'both'])->when($record->company, fn ($q) => $q->whereRaw('LOWER(name) = ?', [mb_strtolower($record->company)]))->when(! $record->company, fn ($q) => $q->whereRaw('1 = 0'))->value('id'),
                            'with_opportunity' => \App\Services\Sales\Sales::can('view'), 'opportunity_name' => ($record->company ?: $record->name).': Prompt Aid', 'opportunity_amount' => $record->value,
                            'opportunity_close_date' => now()->addDays(30)->toDateString(), 'opportunity_stage_id' => \App\Services\Sales\Sales::ready() ? \App\Models\Sales\Stage::firstOpenId() : null])
                        ->schema([Grid::make(2)->schema([
                            Select::make('existing_contact_id')->label('Existing customer')->options(fn () => Contact::options('customer'))->searchable()->placeholder('No: create a new customer')->live()->columnSpanFull(),
                            TextInput::make('company')->label('Customer name')->required(fn (Get $get) => ! $get('existing_contact_id'))->visible(fn (Get $get) => ! $get('existing_contact_id'))->maxLength(255),
                            TextInput::make('email')->label('Accounts email')->email()->visible(fn (Get $get) => ! $get('existing_contact_id')),
                            TextInput::make('registration_number')->label('Company / practice reg. no.')->maxLength(40)->visible(fn (Get $get) => ! $get('existing_contact_id')),
                            TextInput::make('vat_number')->label('VAT number')->maxLength(30)->visible(fn (Get $get) => ! $get('existing_contact_id')),
                            Textarea::make('address')->rows(2)->columnSpanFull()->visible(fn (Get $get) => ! $get('existing_contact_id')),
                            // Sales suite: open the deal at the same time.
                            \Filament\Forms\Components\Toggle::make('with_opportunity')->label('Also open a sales opportunity')->live()->columnSpanFull()
                                ->visible(fn () => \App\Services\Sales\Sales::can('view')),
                            TextInput::make('opportunity_name')->label('Opportunity')->maxLength(255)->columnSpanFull()
                                ->visible(fn (Get $get) => (bool) $get('with_opportunity'))->required(fn (Get $get) => (bool) $get('with_opportunity')),
                            TextInput::make('opportunity_amount')->label('Amount (excl. VAT)')->numeric()->prefix('R')->minValue(0)
                                ->visible(fn (Get $get) => (bool) $get('with_opportunity')),
                            \Filament\Forms\Components\DatePicker::make('opportunity_close_date')->label('Expected close')->native(false)
                                ->visible(fn (Get $get) => (bool) $get('with_opportunity'))->required(fn (Get $get) => (bool) $get('with_opportunity')),
                            Select::make('opportunity_stage_id')->label('Stage')->options(fn () => \App\Models\Sales\Stage::openOptions())
                                ->visible(fn (Get $get) => (bool) $get('with_opportunity')),
                        ])])
                        ->action(function (Lead $record, array $data, $livewire) use ($svc) {
                            $deal = ! empty($data['with_opportunity']) && \App\Services\Sales\Sales::can('view');
                            [$c, $o] = Acc::orHalt(fn () => \Illuminate\Support\Facades\DB::transaction(function () use ($svc, $record, $data, $deal) {
                                $c = $svc()->convert($record, $data, Auth::user());

                                return [$c, $deal ? app(\App\Services\Sales\OpportunityService::class)->fromLead($record->refresh(), $c, $data, Auth::user()) : null];
                            }), $deal ? 'Won! Customer and opportunity created' : 'Won! Customer created');
                            $livewire->redirect($o ? \App\Filament\Resources\Sales\Opportunities\OpportunityResource::getUrl('edit', ['record' => $o->id]) : CustomerResource::getUrl('edit', ['record' => $c->id]));
                        }),
                    Action::make('lost')->label('Lost')->icon('heroicon-o-x-circle')->color('danger')->visible(fn (Lead $record) => Crm::can('manage') && $record->isOpen())
                        ->schema([Select::make('reason')->options(array_combine($r = ['Chose a competitor', 'Too expensive', 'No budget now', 'Not the right fit', 'No response', 'Already on another platform'], $r) + ['other' => 'Other…'])->required()->live(),
                            TextInput::make('other')->label('Reason')->required()->maxLength(200)->visible(fn (Get $get) => $get('reason') === 'other')])
                        ->action(fn (Lead $record, array $data) => Acc::orHalt(fn () => $svc()->markLost($record, $data['reason'] === 'other' ? $data['other'] : $data['reason'], Auth::user()), 'Marked as lost')),
                    Action::make('junk')->label('Junk / spam')->icon('heroicon-o-trash')->color('gray')->requiresConfirmation()->visible(fn (Lead $record) => Crm::can('manage') && $record->isOpen())
                        ->action(fn (Lead $record) => Acc::orHalt(fn () => $svc()->markLost($record, '', Auth::user(), true), 'Marked as junk')),
                    Action::make('reopen')->label('Reopen')->icon('heroicon-o-arrow-uturn-left')->requiresConfirmation()->visible(fn (Lead $record) => Crm::can('manage') && ($record->is_lost || $record->is_junk))
                        ->action(fn (Lead $record) => Acc::orHalt(fn () => $svc()->reopen($record, Auth::user()), 'Reopened')),
                    Action::make('customer')->label('Customer record')->icon('heroicon-o-building-office')->visible(fn (Lead $record) => (bool) $record->contact_id)
                        ->url(fn (Lead $record) => CustomerResource::getUrl('edit', ['record' => $record->contact_id])),
                    \Filament\Actions\DeleteAction::make(),
                ])->label('More')->button()->color('gray'),
            ])
            ->toolbarActions([BulkActionGroup::make([
                BulkAction::make('sequence')->label('Start email sequence…')->icon('heroicon-o-queue-list')->visible(fn () => \App\Services\Marketing\Marketing::can('manage'))
                    ->schema([Select::make('sequence_id')->label('Sequence')->options(fn () => \App\Models\Marketing\Sequence::options())->required()])
                    ->action(function (Collection $records, array $data) {
                        [$added, $skipped] = app(\App\Services\Marketing\SequenceService::class)->enrollMany(\App\Models\Marketing\Sequence::query()->findOrFail($data['sequence_id']), $records, Auth::user());
                        $n = \Filament\Notifications\Notification::make()->title($added.' lead(s) added')->success();
                        if ($skipped) {
                            $n->warning()->body('Not added: '.implode(' ', array_slice($skipped, 0, 5)))->persistent();
                        }
                        $n->send();
                    }),
                BulkAction::make('assign')->label('Assign to…')->icon('heroicon-o-user')->visible(fn () => Crm::can('manage'))
                    ->schema([Select::make('user_id')->label('Owner')->options(fn () => Crm::staffOptions())->required()])
                    ->action(fn (Collection $records, array $data) => $records->each(fn (Lead $l) => $svc()->update($l, ['assigned_to' => (int) $data['user_id']], Auth::user()))),
                BulkAction::make('stage')->label('Move to stage…')->icon('heroicon-o-arrows-right-left')->visible(fn () => Crm::can('manage'))
                    ->schema([Select::make('status_id')->label('Stage')->options(fn () => LeadStatus::options())->required()])
                    ->action(fn (Collection $records, array $data) => $records->filter->isOpen()->each(fn (Lead $l) => $svc()->move($l, (int) $data['status_id'], null, Auth::user()))),
            ])]);
    }

    public static function detail(Lead $l): HtmlString
    {
        $row = fn ($k, $v) => $v ? '<div style="display:grid;grid-template-columns:130px 1fr;gap:8px;padding:3px 0"><span style="color:#6b7280">'.e($k).'</span><span>'.$v.'</span></div>' : '';
        $head = $row('Reference', e($l->reference)).$row('Stage', CrmUi::badge($l->stateLabel(), $l->status?->color ?? '#6b7280')).$row('Contact', e($l->name.($l->title ? ' · '.$l->title : '')))
            .$row('Email', $l->email ? '<a href="mailto:'.e($l->email).'" style="color:#D0211C">'.e($l->email).'</a>' : null)
            .$row('Phone', $l->phone ? '<a href="tel:'.e(preg_replace('/[^\d+]/', '', $l->phone)).'" style="color:#D0211C">'.e($l->phone).'</a>' : null)
            .$row('Business', e(collect([$l->segment ? Crm::SEGMENTS[$l->segment] : null, $l->city, $l->province ? Crm::PROVINCES[$l->province] ?? $l->province : null])->filter()->implode(' · ')))
            .$row('Website', $l->website ? '<a href="'.e($l->website).'" target="_blank" rel="noopener" style="color:#D0211C">'.e($l->website).'</a>' : null)
            .$row('Value', $l->value ? e(Crm::money($l->value)) : null).$row('Source', e($l->source?->name)).$row('Owner', e($l->assignee?->name))
            .$row('Notes', $l->description ? '<span style="white-space:pre-line">'.e($l->description).'</span>' : null);
        $rem = $l->reminders()->whereNull('done_at')->orderBy('remind_at')->get()->map(fn ($r) => '<div style="font-size:13px">⏰ '.e($r->remind_at->format('D j M H:i')).' · '.e($r->note).'</div>')->implode('');
        $props = $l->proposals()->get()->map(fn ($p) => '<div style="font-size:13px"><a href="'.e(ProposalResource::getUrl('edit', ['record' => $p->id])).'" style="color:#D0211C">'.e($p->number).'</a> · '.e($p->subject).' · '.e(\App\Models\Crm\Proposal::STATUSES[$p->status]).' · '.e(Crm::money($p->total)).'</div>')->implode('');

        return new HtmlString('<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px"><div style="font-size:14px">'.$head
            .($rem ? '<div style="margin-top:12px"><b>Reminders</b>'.$rem.'</div>' : '').($props ? '<div style="margin-top:12px"><b>Proposals</b>'.$props.'</div>' : '')
            .'</div><div><div style="font-weight:700;margin-bottom:6px">Timeline</div>'.CrmUi::timeline('lead', $l->id).'</div></div>');
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeads::route('/')];
    }
}
