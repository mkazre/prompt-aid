<?php

namespace App\Filament\Resources\Crm\Setup\Items;

use App\Filament\Resources\Crm\Setup\Items\Pages\ManageItems;
use App\Models\Accounting\Account;
use App\Models\Accounting\TaxRate;
use App\Models\Crm\Item;
use App\Services\Crm\Crm;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → CRM setup → Products & services. */
class ItemResource extends Resource
{
    protected static ?string $model = Item::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static string|UnitEnum|null $navigationGroup = Crm::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Products & services';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'crm/setup/items';

    public static function canViewAny(): bool
    {
        return Crm::can('setup');
    }

    public static function canCreate(): bool
    {
        return Crm::can('setup');
    }

    public static function canEdit(Model $record): bool
    {
        return Crm::can('setup');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            TextInput::make('name')->required()->maxLength(255)->columnSpan(2),
            TextInput::make('group')->label('Group')->maxLength(60)->datalist(fn () => Item::query()->whereNotNull('group')->distinct()->orderBy('group')->pluck('group')->all()),
            TextInput::make('unit')->label('Priced per')->maxLength(30)->placeholder('month, employee, visit, once')->datalist(['month', 'year', 'employee', 'visit', 'once', 'hour', 'user']),
            TextInput::make('unit_price')->label('Price (excl. VAT)')->numeric()->prefix('R')->step(0.01)->required()->default(0),
            Select::make('tax_rate_id')->label('VAT')->options(fn () => TaxRate::options())->default(fn () => TaxRate::defaultId()),
            Select::make('account_id')->label('Income account')->options(fn () => Account::options(['income']))->searchable()->helperText('Needed to turn a proposal into an invoice.'),
            Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            Textarea::make('description')->rows(2)->maxLength(2000)->columnSpan(2),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->modifyQueryUsing(fn ($query) => $query->with('account'))
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable()->description(fn (Item $r) => $r->group),
                TextColumn::make('unit_price')->label('Price')->formatStateUsing(fn ($state, Item $r) => Crm::money($state).($r->unit ? ' / '.$r->unit : ''))->alignEnd()->sortable(),
                TextColumn::make('account.name')->label('Income account')->placeholder('—')->toggleable(),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->filters([SelectFilter::make('group')->options(fn () => Item::query()->whereNotNull('group')->distinct()->orderBy('group')->pluck('group', 'group')->all())])
            ->recordActions([EditAction::make()->modalWidth('3xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageItems::route('/')];
    }
}
