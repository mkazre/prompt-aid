<?php

namespace App\Filament\Resources\Sales\Visits;

use App\Filament\Pages\Sales\MyDayPage;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Visits\Pages\ManageVisits;
use App\Models\Accounting\Contact;
use App\Models\Sales\Opportunity;
use App\Models\Sales\Visit;
use App\Services\Sales\Sales;
use App\Services\Sales\VisitService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Sales → Field visits: planned, on-site and finished customer visits with their GPS check-ins. */
class VisitResource extends Resource
{
    protected static ?string $model = Visit::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static string|UnitEnum|null $navigationGroup = Sales::GROUP;

    protected static ?string $navigationLabel = 'Field visits';

    protected static ?string $modelLabel = 'visit';

    protected static ?string $pluralModelLabel = 'field visits';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'sales/visits';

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
        return Sales::can('view') && $record->status === 'planned' && ($record->user_id === Auth::id() || Sales::can('manage'));
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return VisitService::visible(parent::getEloquentQuery());
    }

    /**
     * The plan-a-visit fields. $customerId / $opportunityId fix the customer (and deal) when planning from their page.
     *
     * @return list<\Filament\Schemas\Components\Component>
     */
    public static function planFields(?int $customerId = null, ?int $opportunityId = null): array
    {
        return [Grid::make(2)->schema([
            Select::make('contact_id')->label('Customer')->options(fn () => Contact::options('customer'))->searchable()->required()->live()
                ->default($customerId)->disabled($customerId !== null)->dehydrated()
                ->afterStateUpdated(fn (Set $set) => $set('opportunity_id', null)),
            Select::make('opportunity_id')->label('For the deal')->placeholder('None')->searchable()->default($opportunityId)->disabled($opportunityId !== null)->dehydrated()
                ->options(fn (Get $get) => $get('contact_id') ? Sales::visible(Opportunity::query())->where('contact_id', $get('contact_id'))
                    ->where(fn ($q) => $q->where('status', 'open')->when($opportunityId, fn ($w) => $w->orWhere('id', $opportunityId)))
                    ->orderBy('close_date')->get()->mapWithKeys(fn (Opportunity $o) => [$o->id => $o->label()])->all() : []),
            TextInput::make('purpose')->label('Purpose')->required()->maxLength(160)->datalist(Visit::PURPOSES)->placeholder('e.g. Product demo'),
            DateTimePicker::make('planned_at')->label('When')->required()->native(false)->seconds(false)->minutesStep(15)
                ->default(fn () => now()->addHour()->startOfHour()->toDateTimeString()),
            Select::make('user_id')->label('Rep')->options(fn () => Sales::repOptions())->default(fn () => Auth::id())->required()->searchable()
                ->visible(fn () => Sales::can('manage')),
        ])];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::planFields());
    }

    public static function statusBadge(Visit $v): string
    {
        return Visit::STATUSES[$v->displayStatus()] ?? $v->status;
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'opportunity', 'user']))
            ->defaultSort('planned_at', 'desc')
            ->columns([
                TextColumn::make('planned_at')->label('When')->dateTime('D j M, H:i')->sortable()->weight('bold')
                    ->description(fn (Visit $r) => $r->checked_in_at ? 'In '.$r->checked_in_at->format('H:i').($r->checked_out_at ? ' · out '.$r->checked_out_at->format('H:i') : '') : null),
                TextColumn::make('customer.name')->label('Customer')->searchable()->wrap()->description(fn (Visit $r) => $r->purpose.($r->opportunity ? ' · '.$r->opportunity->number : '')),
                TextColumn::make('user.name')->label('Rep')->visible(fn () => Sales::can('manage')),
                TextColumn::make('status')->badge()->state(fn (Visit $r) => self::statusBadge($r))
                    ->color(fn (Visit $r) => Visit::STATUS_COLORS[$r->displayStatus()] ?? 'gray'),
                TextColumn::make('check_in_distance')->label('Check-in')->placeholder('—')
                    ->state(fn (Visit $r) => ! $r->checked_in_at ? null : ($r->check_in_distance === null ? 'No customer location' : ($r->off_site ? 'Off site · ' : 'On site · ').number_format($r->check_in_distance).' m'))
                    ->color(fn (Visit $r) => $r->off_site ? 'danger' : ($r->check_in_distance !== null ? 'success' : 'gray'))->badge(),
                TextColumn::make('outcome')->formatStateUsing(fn ($state) => Visit::OUTCOMES[$state] ?? $state)->placeholder('—')->wrap()
                    ->description(fn (Visit $r) => $r->status === 'cancelled' ? ($r->cancel_reason ?: 'Cancelled') : ($r->notes ? str($r->notes)->limit(90) : null)),
            ])
            ->filters([
                SelectFilter::make('user_id')->label('Rep')->options(fn () => Sales::repOptions())->visible(fn () => Sales::can('manage')),
                SelectFilter::make('outcome')->options(Visit::OUTCOMES),
                SelectFilter::make('off_site')->label('Check-in')->options(['1' => 'Off site', '0' => 'On site']),
            ])
            ->recordActions([
                Action::make('checkin')->label('Check in')->icon('heroicon-o-map-pin')->color('primary')
                    ->url(fn () => MyDayPage::getUrl())
                    ->visible(fn (Visit $r) => in_array($r->status, ['planned', 'in_progress'], true) && $r->user_id === Auth::id() && $r->planned_at->lte(now()->endOfDay())),
                EditAction::make()->label('Change')->modalWidth('2xl')
                    ->visible(fn (Visit $record) => $record->status === 'planned' && ($record->user_id === Auth::id() || Sales::can('manage')))
                    ->using(fn (Visit $record, array $data) => Acc::orHalt(fn () => app(VisitService::class)->save($record, $data, Auth::user()))),
                self::cancelAction(),
            ]);
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')->label('Cancel')->icon('heroicon-o-x-mark')->color('gray')
            ->visible(fn (Visit $record) => $record->status === 'planned' && ($record->user_id === Auth::id() || Sales::can('manage')))
            ->schema([TextInput::make('reason')->label('Why?')->maxLength(255)->placeholder('e.g. Customer rescheduled')])
            ->action(fn (Visit $record, array $data) => Acc::orHalt(fn () => app(VisitService::class)->cancel($record, $data['reason'] ?? null, Auth::user()), 'Visit cancelled'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageVisits::route('/')];
    }
}
