<?php

namespace App\Filament\Resources\Sales\Opportunities;

use App\Filament\Resources\Sales\Opportunities\Pages\CreateOpportunity;
use App\Filament\Resources\Sales\Opportunities\Pages\EditOpportunity;
use App\Filament\Resources\Sales\Opportunities\Pages\ListOpportunities;
use App\Filament\Resources\Sales\Opportunities\RelationManagers;
use App\Models\Accounting\Contact;
use App\Models\Crm\Item;
use App\Models\Crm\LeadSource;
use App\Models\Sales\Opportunity;
use App\Models\Sales\PriceBook;
use App\Models\Sales\Stage;
use App\Services\Crm\Crm;
use App\Services\Sales\OpportunityService;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Staff → Sales → Opportunities: deals with a customer, their products, stage and expected close. */
class OpportunityResource extends Resource
{
    protected static ?string $model = Opportunity::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static string|UnitEnum|null $navigationGroup = Sales::GROUP;

    protected static ?string $navigationLabel = 'Opportunities';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'sales/opportunities';

    protected static ?string $recordTitleAttribute = 'number';

    public const APPROVAL_COLORS = ['none' => 'gray', 'needed' => 'warning', 'pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];

    public const STATUS_COLORS = ['open' => 'info', 'won' => 'success', 'lost' => 'danger'];

    public static function canViewAny(): bool
    {
        return Sales::can('view');
    }

    public static function canCreate(): bool
    {
        return Sales::can('view');
    }

    public static function canEdit(Model $record): bool
    {
        return Sales::can('view') && (Sales::can('manage') || $record->owner_id === Auth::id());
    }

    public static function canDelete(Model $record): bool
    {
        return Sales::can('manage') && ! $record->proposals()->exists();
    }

    /** Reps see their own deals; managers see everyone's. */
    public static function getEloquentQuery(): Builder
    {
        return Sales::visible(parent::getEloquentQuery());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Deal')->columns(3)->columnSpanFull()->schema([
                TextInput::make('name')->label('Opportunity')->required()->maxLength(255)->columnSpan(3)->placeholder('e.g. Sunrise Practice: 3 doctors on Prompt Aid'),
                Select::make('contact_id')->label('Customer')->options(fn () => Contact::options('customer'))->searchable()->required()->live()
                    ->default(fn () => request()->integer('customer') ?: null)
                    ->afterStateUpdated(function ($state, Set $set) {
                        if ($c = Contact::query()->find($state)) {
                            $set('price_book_id', PriceBook::forSegment($c->segment)?->id);
                        }
                    })->columnSpan(2),
                Select::make('owner_id')->label('Owner')->options(fn () => Sales::repOptions())->default(fn () => Auth::id())->required()->searchable()
                    ->disabled(fn () => ! Sales::can('manage'))->dehydrated()->helperText(fn () => Sales::can('manage') ? null : 'A sales manager can hand the deal to someone else.'),
                Select::make('stage_id')->label('Stage')->options(fn () => Stage::openOptions())->default(fn () => Stage::firstOpenId())->required()->live()
                    ->visible(fn (?Opportunity $record) => ! $record || $record->isOpen())
                    ->afterStateUpdated(function ($state, Set $set) {
                        if ($s = Stage::query()->find($state)) {
                            $set('probability', $s->probability);
                            $set('forecast_category', $s->forecast_category);
                        }
                    }),
                DatePicker::make('close_date')->label('Expected close')->required()->native(false)->default(fn () => now()->addDays(30)->toDateString()),
                Select::make('type')->options(Opportunity::TYPES)->default('new')->required(),
                TextInput::make('probability')->label('Probability')->numeric()->minValue(0)->maxValue(99)->suffix('%')->placeholder('From the stage')
                    ->helperText('Set by the stage; change it if you know better.'),
                Select::make('forecast_category')->label('Forecast')->options(collect(Stage::CATEGORIES)->except('closed')->all())->placeholder('From the stage'),
                Select::make('source_id')->label('Source')->options(fn () => LeadSource::options())->searchable()->columnSpan(1),
                Select::make('territory_id')->label('Territory')->options(fn () => \App\Models\Sales\Territory::options())->placeholder('From the customer')
                    ->disabled(fn () => ! Sales::can('manage'))->dehydrated(fn () => Sales::can('manage'))
                    ->helperText(fn () => Sales::can('manage') ? 'Blank follows the customer\'s territory.' : 'Follows the customer.'),
                Select::make('agent_id')->label('Referred by agent')->options(fn () => \App\Models\Sales\Agent::options())->searchable()->placeholder('No agent')
                    ->visible(fn (?Opportunity $record) => Sales::can('manage') || $record?->agent_id)->disabled(fn () => ! Sales::can('manage'))->dehydrated(fn () => Sales::can('manage'))
                    ->helperText('The agent earns commission on this deal under their plan.'),
                Select::make('campaign_id')->label('Marketing campaign')->options(fn () => \App\Models\Marketing\Campaign::options())->searchable()->placeholder('None')
                    ->visible(fn (?Opportunity $record) => \App\Services\Marketing\Marketing::ready() && (Sales::can('manage') || $record?->campaign_id))
                    ->disabled(fn () => ! Sales::can('manage'))->dehydrated(fn () => Sales::can('manage'))
                    ->helperText('Counts this deal in the campaign\'s ROI.'),
                TextInput::make('next_step')->label('Next step')->maxLength(255)->columnSpan(3)->placeholder('e.g. Demo for the practice manager on Thursday'),
                Textarea::make('description')->label('Notes')->rows(3)->maxLength(5000)->columnSpanFull(),
            ]),
            Section::make('Products')->columnSpanFull()->schema([
                Select::make('price_book_id')->label('Price book')->options(fn () => PriceBook::options())->live()
                    ->default(fn () => PriceBook::forSegment(Contact::query()->whereKey(request()->integer('customer'))->value('segment'))?->id)
                    ->helperText('New lines take their price from this book. Lines already added keep their price.'),
                self::linesRepeater(),
                TextInput::make('amount')->label('Amount (excl. VAT)')->numeric()->prefix('R')->minValue(0)->default(0)
                    ->visible(fn (Get $get) => empty($get('lines')))
                    ->helperText('A rough value until you add products. Once there are products, the amount is their total.'),
                Placeholder::make('summary')->hiddenLabel()->content(fn (Get $get) => self::summary($get))->visible(fn (Get $get) => ! empty($get('lines'))),
            ]),
        ]);
    }

    /** Products on the deal: price from the price book (a rep can't change it), discount checked against the limit. */
    public static function linesRepeater(): Repeater
    {
        $svc = fn () => app(OpportunityService::class);
        $book = fn (Get $get) => ($b = $get('../../price_book_id')) ? (int) $b : null;
        $locked = fn (Get $get) => ! Sales::can('manage') && $get('item_id');

        return Repeater::make('lines')->label('Products')->reorderable()->live()->defaultItems(0)->addActionLabel('Add product')
            ->schema([Grid::make(12)->schema([
                Select::make('item_id')->label('Product / service')->options(fn () => Item::options())->searchable()->placeholder('Type your own')->live()->columnSpan(5)
                    ->afterStateUpdated(function ($state, Set $set, Get $get) use ($svc, $book) {
                        if ($i = Item::query()->find($state)) {
                            $set('description', $i->name.($i->unit ? ' (per '.$i->unit.')' : ''));
                            $set('list_price', $svc()->listPrice($i->id, $book($get)));
                            $set('tax_rate_id', $i->tax_rate_id);
                            $set('account_id', $i->account_id);
                        }
                    }),
                TextInput::make('description')->required()->maxLength(255)->columnSpan(7),
                TextInput::make('quantity')->label('Qty')->numeric()->required()->default(1)->minValue(0.01)->live(onBlur: true)->columnSpan(2),
                TextInput::make('list_price')->label('List price')->numeric()->required()->default(0)->minValue(0)->step(0.01)->prefix('R')->live(onBlur: true)->columnSpan(3)
                    ->disabled($locked)->dehydrated()->helperText(fn (Get $get) => $locked($get) ? 'From the price book' : null),
                TextInput::make('discount_percent')->label('Discount')->numeric()->default(0)->minValue(0)->maxValue(100)->suffix('%')->live(onBlur: true)->columnSpan(3)
                    ->helperText(function (Get $get) use ($svc, $book) {
                        $limit = $svc()->repLimitFor(($i = $get('item_id')) ? (int) $i : null, $book($get));
                        $over = (float) $get('discount_percent') > $limit + 0.001;

                        return new HtmlString($over ? '<span style="color:#d97706;font-weight:600">Above '.self::pct($limit).': needs approval</span>' : 'Up to '.self::pct($limit).' without approval');
                    }),
                Placeholder::make('line_total')->label('Line total')->columnSpan(4)
                    ->content(fn (Get $get) => new HtmlString('<b style="font-variant-numeric:tabular-nums">'.e(Crm::money(self::lineTotal($get('quantity'), $get('list_price'), $get('discount_percent')))).'</b>')),
                Hidden::make('tax_rate_id'),
                Hidden::make('account_id'),
            ])]);
    }

    public static function lineTotal($qty, $price, $disc): float
    {
        return round((float) $qty * (float) $price * (1 - min(max((float) $disc, 0), 100) / 100), 2);
    }

    public static function pct(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.').'%';
    }

    private static function summary(Get $get): HtmlString
    {
        $lines = array_values((array) ($get('lines') ?? []));
        $list = 0.0;
        $net = 0.0;
        $max = 0.0;
        foreach ($lines as $l) {
            $list += round((float) ($l['quantity'] ?? 0) * (float) ($l['list_price'] ?? 0), 2);
            $net += self::lineTotal($l['quantity'] ?? 0, $l['list_price'] ?? 0, $l['discount_percent'] ?? 0);
            $max = max($max, (float) ($l['discount_percent'] ?? 0));
        }
        $row = fn ($k, $v, $b = false) => '<div style="display:flex;justify-content:space-between;gap:24px;'.($b ? 'font-weight:800;font-size:15px' : 'color:#6b7280').'"><span>'.$k.'</span><span style="font-variant-numeric:tabular-nums">'.$v.'</span></div>';

        return new HtmlString('<div style="max-width:340px;margin-left:auto;display:flex;flex-direction:column;gap:4px;font-size:14px">'
            .$row('List value', e(Crm::money($list)))
            .($list - $net > 0.004 ? $row('Discount', '− '.e(Crm::money($list - $net)).' (up to '.self::pct($max).')') : '')
            .$row('Deal amount (excl. VAT)', e(Crm::money($net)), true).'</div>');
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'stage', 'owner', 'territory']))
            ->defaultSort('close_date')
            ->columns([
                TextColumn::make('number')->label('No.')->weight('bold')->searchable()->sortable(),
                TextColumn::make('name')->label('Opportunity')->wrap()->extraAttributes(['style' => 'min-width:13rem'])->description(fn (Opportunity $r) => $r->customer?->name)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($w) => $w->where('name', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")))),
                TextColumn::make('stage.name')->label('Stage')->badge()->color(fn (Opportunity $r) => self::STATUS_COLORS[$r->status] ?? 'gray')
                    ->description(fn (Opportunity $r) => $r->isOpen() ? $r->daysInStage().' days in stage' : ($r->status === 'lost' ? $r->lost_reason : null)),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => Crm::money($state))->alignEnd()->sortable()
                    ->description(fn (Opportunity $r) => $r->isOpen() ? 'Weighted '.Crm::money($r->weighted()) : null),
                TextColumn::make('probability')->suffix('%')->alignEnd()->sortable()->toggleable(),
                TextColumn::make('close_date')->label('Close')->date('j M Y')->sortable()
                    ->color(fn (Opportunity $r) => $r->isOverdue() ? 'danger' : null)->description(fn (Opportunity $r) => $r->isOverdue() ? 'Past the close date' : null),
                TextColumn::make('approval_status')->label('Discount')->badge()->formatStateUsing(fn ($state) => Opportunity::APPROVALS[$state] ?? $state)
                    ->color(fn ($state) => self::APPROVAL_COLORS[$state] ?? 'gray')->toggleable(),
                TextColumn::make('owner.name')->label('Owner')->toggleable(),
                TextColumn::make('territory.name')->label('Territory')->toggleable(isToggledHiddenByDefault: true)->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('stage_id')->label('Stage')->options(fn () => Stage::ordered()->pluck('name', 'id')->all()),
                SelectFilter::make('owner_id')->label('Owner')->options(fn () => Sales::repOptions())->visible(fn () => Sales::can('manage')),
                SelectFilter::make('approval_status')->label('Discount approval')->options(Opportunity::APPROVALS),
                SelectFilter::make('type')->options(Opportunity::TYPES),
                SelectFilter::make('territory_id')->label('Territory')->options(fn () => \App\Models\Sales\Territory::options()),
                Filter::make('overdue')->label('Past the close date')->query(fn (Builder $query) => $query->where('status', 'open')->whereDate('close_date', '<', now()->toDateString())),
                Filter::make('stale')->label('No activity for 14 days')->query(fn (Builder $query) => $query->where('status', 'open')
                    ->where(fn ($w) => $w->whereNull('last_activity_at')->orWhere('last_activity_at', '<', now()->subDays(14)))),
            ])
            ->recordActions([EditAction::make()->label('Open')->icon('heroicon-o-arrow-right')]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\TimelineRelationManager::class,
            \App\Filament\Resources\Sales\Visits\VisitsRelationManager::class,
            RelationManagers\ProposalsRelationManager::class,
            RelationManagers\ApprovalsRelationManager::class,
            RelationManagers\HistoryRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListOpportunities::route('/'), 'create' => CreateOpportunity::route('/create'), 'edit' => EditOpportunity::route('/{record}')];
    }
}
