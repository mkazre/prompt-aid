<?php

namespace App\Filament\Resources\Crm\Proposals;

use App\Filament\Resources\Crm\Proposals\Pages\CreateProposal;
use App\Filament\Resources\Crm\Proposals\Pages\EditProposal;
use App\Filament\Resources\Crm\Proposals\Pages\ListProposals;
use App\Filament\Support\CrmUi;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Crm\Lead;
use App\Models\Crm\Proposal;
use App\Services\Crm\Crm;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → CRM → Proposals. */
class ProposalResource extends Resource
{
    protected static ?string $model = Proposal::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Proposals';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'crm/proposals';

    protected static ?string $recordTitleAttribute = 'number';

    public static function canViewAny(): bool
    {
        return Crm::can('view');
    }

    public static function canCreate(): bool
    {
        return Crm::can('manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Crm::can('view');
    }

    /** CRM managers work any proposal; a sales rep works the proposals of their own deals. */
    public static function mayWork(?Proposal $p): bool
    {
        if (Crm::can('manage')) {
            return true;
        }

        return $p && $p->opportunity_id && ($o = $p->opportunity) && \App\Services\Sales\Sales::mayEdit($o);
    }

    public static function canDelete(Model $record): bool
    {
        return Crm::can('manage') && $record->status === 'draft' && ! $record->sent_at;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('To')->columns(3)->schema([
                ToggleButtons::make('to_kind')->label('Proposal for')->options(['customer' => 'A customer', 'lead' => 'A lead'])->inline()->live()->dehydrated(false)
                    ->default(fn () => request()->integer('lead') ? 'lead' : 'customer')
                    ->afterStateHydrated(fn (ToggleButtons $component, ?Proposal $record) => $record ? $component->state($record->contact_id ? 'customer' : 'lead') : null),
                Select::make('contact_id')->label('Customer')->options(fn () => Contact::options('customer'))->searchable()->live()
                    ->default(fn () => request()->integer('customer') ?: null)
                    ->visible(fn (Get $get) => $get('to_kind') !== 'lead')->required(fn (Get $get) => $get('to_kind') !== 'lead')
                    ->afterStateUpdated(function ($state, Set $set) {
                        if ($c = Contact::query()->find($state)) {
                            $p = $c->people()->where('is_active', true)->get();
                            $who = $p->firstWhere('gets_contracts', true) ?? $p->firstWhere('is_primary', true) ?? $p->first();
                            $set('to_name', $who?->name ?? $c->name);
                            $set('to_email', $who?->email ?? $c->email);
                        }
                    })->columnSpan(2),
                Select::make('lead_id')->label('Lead')->searchable()->live()
                    ->options(fn () => Lead::query()->open()->orderBy('company')->get()->mapWithKeys(fn (Lead $l) => [$l->id => $l->label()])->all())
                    ->default(fn () => request()->integer('lead') ?: null)
                    ->visible(fn (Get $get) => $get('to_kind') === 'lead')->required(fn (Get $get) => $get('to_kind') === 'lead')
                    ->afterStateUpdated(function ($state, Set $set) {
                        if ($l = Lead::query()->find($state)) {
                            $set('to_name', $l->name);
                            $set('to_email', $l->email);
                        }
                    })->columnSpan(2),
                TextInput::make('to_name')->label('Attention')->maxLength(255),
                TextInput::make('to_email')->label('Email to')->email()->maxLength(255),
                Select::make('assigned_to')->label('Prepared by')->options(fn () => Crm::staffOptions())->default(fn () => Auth::id())->searchable(),
            ]),
            Section::make('Proposal')->columns(3)->schema([
                TextInput::make('subject')->required()->maxLength(255)->columnSpan(3)->placeholder('e.g. Practice software for Sunninghill Family Practice'),
                DatePicker::make('date')->required()->native(false)->default(now()->toDateString()),
                DatePicker::make('valid_until')->label('Valid until')->native(false)
                    ->default(fn () => now()->addDays((int) (AccountingSetting::current()->proposal_valid_days ?: 30))->toDateString()),
                MarkdownEditor::make('content')->label('Introduction / scope')->columnSpanFull()
                    ->toolbarButtons([['bold', 'italic', 'link'], ['heading'], ['bulletList', 'orderedList', 'table'], ['undo', 'redo']])
                    ->helperText('What we propose and why. The price table below is added automatically.'),
            ]),
            Section::make('Pricing')->schema([
                CrmUi::linesRepeater(),
                Placeholder::make('totals')->hiddenLabel()->content(fn (Get $get) => CrmUi::totals($get)),
            ]),
            Section::make('Terms')->collapsed(fn (?Proposal $record) => (bool) $record)->schema([
                Textarea::make('terms')->hiddenLabel()->rows(4)->maxLength(10000)->default(fn () => AccountingSetting::current()->proposal_terms),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'lead', 'assignee']))
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('number')->label('No.')->weight('bold')->searchable()->sortable(),
                TextColumn::make('subject')->wrap()->searchable()->description(fn (Proposal $r) => $r->recipientName().($r->lead_id && ! $r->contact_id ? ' (lead)' : '')),
                TextColumn::make('date')->date('j M Y')->sortable(),
                TextColumn::make('valid_until')->label('Valid until')->date('j M Y')->sortable()->toggleable()
                    ->color(fn (Proposal $r) => in_array($r->status, Proposal::OPEN, true) && $r->valid_until?->lt(now()->addDays(3)) ? 'warning' : null),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Proposal::STATUSES[$state] ?? $state)->color(fn ($state) => Proposal::COLORS[$state] ?? 'gray')
                    ->description(fn (Proposal $r) => $r->invoice_id ? 'Invoiced' : ($r->estimate_id ? 'Quote made' : ($r->viewed_at && $r->status === 'viewed' ? 'Opened '.$r->viewed_at->diffForHumans() : null))),
                TextColumn::make('total')->formatStateUsing(fn ($state) => Crm::money($state))->alignEnd()->sortable(),
                TextColumn::make('assignee.name')->label('By')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(Proposal::STATUSES),
                Filter::make('open')->label('Waiting for the customer')->query(fn (Builder $query) => $query->whereIn('status', Proposal::OPEN)),
                Filter::make('mine')->label('Mine')->query(fn (Builder $query) => $query->where('assigned_to', Auth::id())),
                Filter::make('uninvoiced')->label('Accepted, not invoiced')->query(fn (Builder $query) => $query->where('status', 'accepted')->whereNull('invoice_id')->whereNull('estimate_id')),
            ])
            ->recordActions([\Filament\Actions\EditAction::make()->label('Open')->icon('heroicon-o-arrow-right')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListProposals::route('/'), 'create' => CreateProposal::route('/create'), 'edit' => EditProposal::route('/{record}')];
    }
}
