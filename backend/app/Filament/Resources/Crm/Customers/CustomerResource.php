<?php

namespace App\Filament\Resources\Crm\Customers;

use App\Filament\Resources\Crm\Customers\Pages\EditCustomer;
use App\Filament\Resources\Crm\Customers\Pages\ListCustomers;
use App\Filament\Resources\Crm\Customers\RelationManagers;
use App\Models\Accounting\Contact;
use App\Models\Accounting\Invoice;
use App\Services\Crm\ContractService;
use App\Services\Crm\Crm;
use App\Services\Finance\Accounts as PlatformAccounts;
use BackedEnum;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Staff → CRM → Customers: the accounting customers, with everything the CRM knows about them. */
class CustomerResource extends Resource
{
    protected static ?string $model = Contact::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Customers';

    protected static ?string $modelLabel = 'customer';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'crm/customers';

    protected static ?string $recordTitleAttribute = 'name';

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

    public static function canDelete(Model $record): bool
    {
        return false; // customers carry invoices: archive them in Accounting → Contacts instead
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('type', ['customer', 'both']);
    }

    public static function form(Schema $schema): Schema
    {
        $ro = ! Crm::can('manage');

        return $schema->components([
            Section::make()->schema([Placeholder::make('overview')->hiddenLabel()->content(fn (?Contact $record) => $record ? self::overview($record) : null)])
                ->visible(fn (?Contact $record) => (bool) $record?->exists)->columnSpanFull(),
            Section::make('Business')->columns(3)->disabled($ro)->schema([
                TextInput::make('name')->label('Customer name')->required()->maxLength(255)->columnSpan(2),
                Select::make('segment')->label('Type of business')->options(Crm::SEGMENTS),
                Select::make('crm_status')->label('Relationship')->options(Crm::CUSTOMER_STATUSES)->default('active'),
                Select::make('owner_id')->label('Account manager')->options(fn () => Crm::staffOptions())->default(fn () => Auth::id())->searchable(),
                Select::make('type')->label('In the books as')->options(Contact::TYPES)->default('customer')->required()
                    ->helperText('"Customer & supplier" if we also pay them (e.g. a provider on the marketplace).'),
                TextInput::make('email')->label('Accounts email')->email()->maxLength(255),
                TextInput::make('phone')->tel()->maxLength(40),
                TextInput::make('website')->maxLength(255)->url(),
                TextInput::make('registration_number')->label('Company / practice reg. no.')->maxLength(40),
                TextInput::make('vat_number')->label('VAT number')->maxLength(30),
                Placeholder::make('party')->label('Prompt Aid account')->visible(fn (?Contact $record) => (bool) $record?->party_type)
                    ->content(fn (?Contact $record) => $record?->party_type ? (PlatformAccounts::TYPES[$record->party_type] ?? $record->party_type).' · '.PlatformAccounts::label($record->party_type, (int) $record->party_id) : null),
                Textarea::make('address')->rows(2)->columnSpan(2),
                Grid::make(1)->schema([TextInput::make('city')->maxLength(80), Select::make('province')->options(Crm::PROVINCES)])->columnSpan(1),
                Select::make('territory_id')->label('Sales territory')->options(fn () => \App\Models\Sales\Territory::options())->placeholder('By province')
                    ->visible(fn () => \App\Services\Sales\Sales::ready())->helperText('Blank: the territory covering the province.'),
                TextInput::make('lat')->label('Latitude')->numeric()->minValue(-90)->maxValue(90)->visible(fn () => \App\Services\Sales\Sales::ready())
                    ->helperText('For field-visit check-ins. A rep can also save it on site.'),
                TextInput::make('lng')->label('Longitude')->numeric()->minValue(-180)->maxValue(180)->visible(fn () => \App\Services\Sales\Sales::ready()),
                Textarea::make('notes')->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function overview(Contact $c): HtmlString
    {
        $inv = Invoice::query()->where('contact_id', $c->id)->whereIn('status', ['approved', 'partial'])->get();
        $due = $inv->sum(fn ($i) => $i->balanceDue());
        $overdue = $inv->filter(fn ($i) => $i->due_date && $i->due_date->lt(now()->startOfDay()))->sum(fn ($i) => $i->balanceDue());
        $year = (float) Invoice::query()->where('contact_id', $c->id)->whereIn('status', ['approved', 'partial', 'paid'])->where('date', '>=', now()->subYear()->toDateString())->sum('total');
        $tile = fn ($label, $value, $sub = null, $color = null) => '<div style="border:1px solid rgba(127,127,127,.18);border-radius:12px;padding:10px 14px">'
            .'<div style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6b7280">'.e($label).'</div>'
            .'<div style="font-size:20px;font-weight:800;font-variant-numeric:tabular-nums'.($color ? ';color:'.$color : '').'">'.e($value).'</div>'
            .($sub ? '<div style="font-size:12px;color:#6b7280">'.e($sub).'</div>' : '').'</div>';

        return new HtmlString('<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px">'
            .$tile('Owes us', Crm::money($due), $overdue > 0 ? Crm::money($overdue).' overdue' : 'Nothing overdue', $overdue > 0 ? '#C8102E' : null)
            .$tile('Invoiced (12 months)', Crm::money($year))
            .$tile('Active contracts', (string) ContractService::activeFor($c), $c->contracts()->where('status', 'sent')->exists() ? 'Some waiting for signature' : null)
            .$tile('Open proposals', (string) $c->proposals()->whereIn('status', ['sent', 'viewed'])->count(), Crm::money($c->proposals()->whereIn('status', ['sent', 'viewed'])->sum('total')))
            .$tile('Last contact', $c->last_activity_at ? $c->last_activity_at->diffForHumans() : 'Never', $c->owner ? 'Account manager: '.$c->owner->name : 'No account manager')
            .'</div>');
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('owner')->withCount(['people', 'contracts']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Customer')->weight('bold')->searchable(['name', 'email', 'phone', 'registration_number'])->sortable()
                    ->description(fn (Contact $r) => collect([$r->segment ? Crm::SEGMENTS[$r->segment] ?? null : null, $r->city])->filter()->implode(' · ')),
                TextColumn::make('crm_status')->label('Relationship')->badge()->formatStateUsing(fn ($state) => Crm::CUSTOMER_STATUSES[$state] ?? '—')
                    ->color(fn ($state) => Crm::CUSTOMER_COLORS[$state] ?? 'gray')->placeholder('—'),
                TextColumn::make('owner.name')->label('Account manager')->placeholder('—')->toggleable(),
                TextColumn::make('people_count')->label('People')->alignEnd()->toggleable(),
                TextColumn::make('contracts_count')->label('Contracts')->alignEnd()->toggleable(),
                TextColumn::make('last_activity_at')->label('Last contact')->since()->placeholder('Never')->sortable()
                    ->color(fn (Contact $r) => ! $r->last_activity_at || $r->last_activity_at->lt(now()->subDays(60)) ? 'warning' : null),
                TextColumn::make('email')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('segment')->label('Type of business')->options(Crm::SEGMENTS),
                SelectFilter::make('crm_status')->label('Relationship')->options(Crm::CUSTOMER_STATUSES),
                SelectFilter::make('owner_id')->label('Account manager')->options(fn () => Crm::staffOptions()),
                SelectFilter::make('province')->options(Crm::PROVINCES),
                Filter::make('mine')->label('My customers')->query(fn (Builder $query) => $query->where('owner_id', Auth::id())),
                Filter::make('quiet')->label('No contact in 60 days')->query(fn (Builder $query) => $query->where(fn ($q2) => $q2->whereNull('last_activity_at')->orWhere('last_activity_at', '<', now()->subDays(60)))),
                Filter::make('active')->label('Active in the books')->default()->query(fn (Builder $query) => $query->where('is_active', true)),
            ])
            ->recordActions([\Filament\Actions\EditAction::make()->label('Open')->icon('heroicon-o-arrow-right')]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\PeopleRelationManager::class,
            RelationManagers\TimelineRelationManager::class,
            RelationManagers\OpportunitiesRelationManager::class,
            \App\Filament\Resources\Sales\Visits\VisitsRelationManager::class,
            RelationManagers\ProposalsRelationManager::class,
            RelationManagers\ContractsRelationManager::class,
            RelationManagers\ProjectsRelationManager::class,
            RelationManagers\InvoicesRelationManager::class,
            RelationManagers\CredentialsRelationManager::class,
            RelationManagers\SupportTicketsRelationManager::class,
            RelationManagers\RemindersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListCustomers::route('/'), 'edit' => EditCustomer::route('/{record}')];
    }
}
