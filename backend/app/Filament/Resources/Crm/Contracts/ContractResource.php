<?php

namespace App\Filament\Resources\Crm\Contracts;

use App\Filament\Resources\Crm\Contracts\Pages\CreateContract;
use App\Filament\Resources\Crm\Contracts\Pages\EditContract;
use App\Filament\Resources\Crm\Contracts\Pages\ListContracts;
use App\Models\Accounting\Contact;
use App\Models\Crm\Contract;
use App\Models\Crm\ContractType;
use App\Services\Crm\Crm;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → CRM → Contracts: e-signed agreements with renewal reminders. */
class ContractResource extends Resource
{
    protected static ?string $model = Contract::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Contracts';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'crm/contracts';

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

    public static function canDelete(Model $record): bool
    {
        return Crm::can('manage') && $record->status === 'draft' && ! $record->sent_at;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Contract')->columns(3)->schema([
                Select::make('contact_id')->label('Customer')->options(fn () => Contact::options('customer'))->searchable()->required()
                    ->default(fn () => request()->integer('customer') ?: null)->columnSpan(2),
                Select::make('type_id')->label('Type')->live()
                    ->options(fn () => ContractType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        $t = ContractType::query()->find($state);
                        if (! $t) {
                            return;
                        }
                        if (trim((string) $get('content')) === '' || $get('content') === $get('_template')) {
                            $set('content', $t->template);
                            $set('_template', $t->template);
                        }
                        if (! $get('subject')) {
                            $set('subject', $t->name);
                        }
                        if ($t->default_months && $get('start_date') && ! $get('end_date')) {
                            $set('end_date', Carbon::parse($get('start_date'))->addMonths($t->default_months)->subDay()->toDateString());
                        }
                    }),
                Hidden::make('_template')->dehydrated(false),
                TextInput::make('subject')->required()->maxLength(255)->columnSpan(2),
                TextInput::make('value')->label('Contract value')->numeric()->prefix('R')->step(0.01)->helperText('Per year or in total, as the contract says.'),
                DatePicker::make('start_date')->label('Starts')->required()->native(false)->default(now()->toDateString()),
                DatePicker::make('end_date')->label('Ends')->native(false)->helperText('Leave blank for open-ended.')->afterOrEqual('start_date'),
                Select::make('owner_id')->label('Owner')->options(fn () => Crm::staffOptions())->default(fn () => Auth::id())->searchable(),
                Toggle::make('auto_renew')->label('Renews automatically')->helperText('On the end date it extends by the type\'s term (or 12 months).')->inline(false),
                TextInput::make('renewal_notice_days')->label('Remind us before it ends (days)')->numeric()->minValue(1)->maxValue(365)->default(60),
            ]),
            Section::make('Text')->schema([
                MarkdownEditor::make('content')->hiddenLabel()
                    ->toolbarButtons([['bold', 'italic', 'link'], ['heading'], ['bulletList', 'orderedList', 'table'], ['undo', 'redo']])
                    ->helperText('Placeholders are filled in when the customer opens it: {company} {customer} {registration} {customer_address} {start_date} {end_date} {value} {today} {number}. Choosing a type fills in its template. Have the templates checked by your attorney.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $today = now()->toDateString();

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'type', 'owner']))
            ->defaultSort('end_date')
            ->columns([
                TextColumn::make('number')->label('No.')->weight('bold')->searchable()->sortable(),
                TextColumn::make('subject')->wrap()->searchable()->description(fn (Contract $r) => $r->customer?->name),
                TextColumn::make('type.name')->label('Type')->toggleable(),
                TextColumn::make('start_date')->label('Starts')->date('j M Y')->sortable(),
                TextColumn::make('end_date')->label('Ends')->date('j M Y')->sortable()->placeholder('Open-ended')
                    ->description(fn (Contract $r) => $r->auto_renew ? 'Auto-renews' : null),
                TextColumn::make('state')->label('Status')->badge()->state(fn (Contract $r) => $r->state())
                    ->formatStateUsing(fn ($state) => Contract::STATES[$state] ?? $state)->color(fn ($state) => Contract::STATE_COLORS[$state] ?? 'gray')
                    ->description(fn (Contract $r) => $r->status === 'signed' && ! $r->countersigned_at ? 'Needs countersigning' : null),
                TextColumn::make('value')->formatStateUsing(fn ($state) => $state !== null ? Crm::money($state) : '')->alignEnd()->sortable()->toggleable(),
                TextColumn::make('owner.name')->label('Owner')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(Contract::STATUSES),
                Filter::make('active')->label('In force')->query(fn (Builder $query) => $query->where('status', 'signed')->where('start_date', '<=', $today)
                    ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today))),
                Filter::make('expiring')->label('Ending in 90 days')->query(fn (Builder $query) => $query->where('status', 'signed')
                    ->whereBetween('end_date', [$today, now()->addDays(90)->toDateString()])),
                Filter::make('countersign')->label('Needs countersigning')->query(fn (Builder $query) => $query->where('status', 'signed')->whereNull('countersigned_at')),
                SelectFilter::make('type_id')->label('Type')->relationship('type', 'name'),
            ])
            ->recordActions([EditAction::make()->label('Open')->icon('heroicon-o-arrow-right')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListContracts::route('/'), 'create' => CreateContract::route('/create'), 'edit' => EditContract::route('/{record}')];
    }
}
