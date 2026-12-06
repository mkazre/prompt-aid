<?php

namespace App\Filament\Resources\Sales\Setup\Territories;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Setup\Territories\Pages\ManageTerritories;
use App\Models\Sales\Territory;
use App\Services\Crm\Crm;
use App\Services\Sales\Sales;
use App\Services\Sales\TerritoryService;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Sales setup → Territories: sales areas by province, with their reps and manager. */
class TerritoryResource extends Resource
{
    protected static ?string $model = Territory::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static string|UnitEnum|null $navigationGroup = Sales::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Territories';

    protected static ?string $modelLabel = 'territory';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'sales/setup/territories';

    public static function canViewAny(): bool
    {
        return Sales::can('setup');
    }

    public static function canCreate(): bool
    {
        return Sales::can('setup');
    }

    public static function canEdit(Model $record): bool
    {
        return Sales::can('setup');
    }

    public static function canDelete(Model $record): bool
    {
        return Sales::can('setup');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            TextInput::make('name')->required()->maxLength(80)->placeholder('e.g. Gauteng North'),
            ColorPicker::make('color')->default('#2563eb')->required(),
            Select::make('provinces')->label('Provinces')->multiple()->options(Crm::PROVINCES)->columnSpanFull()
                ->helperText('New customers in these provinces land in this territory. You can still move a customer by hand.'),
            Select::make('manager_id')->label('Territory manager')->options(fn () => Sales::managers()->pluck('name', 'id')->all())->searchable(),
            Select::make('members')->label('Reps')->multiple()->searchable()->options(fn () => Sales::repOptions())
                ->afterStateHydrated(fn (Select $component, ?Territory $record) => $component->state($record ? $record->members()->pluck('users.id')->map(fn ($id) => (string) $id)->all() : [])),
            Textarea::make('description')->rows(2)->maxLength(2000)->columnSpanFull(),
            Toggle::make('is_active')->label('Active')->default(true),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['manager', 'members'])->withCount(['customers', 'opportunities' => fn ($o) => $o->where('status', 'open')])
            ->withSum(['opportunities as open_amount' => fn ($o) => $o->where('status', 'open')], 'amount'))
            ->defaultSort('name')
            ->columns([
                ColorColumn::make('color')->label(''),
                TextColumn::make('name')->weight('bold')->searchable()->description(fn (Territory $r) => $r->description ? str($r->description)->limit(80) : null),
                TextColumn::make('provinces')->label('Provinces')->badge()->color('gray')->formatStateUsing(fn ($state) => Crm::PROVINCES[$state] ?? $state)->placeholder('—'),
                TextColumn::make('manager.name')->label('Manager')->placeholder('—'),
                TextColumn::make('members.name')->label('Reps')->listWithLineBreaks()->limitList(3)->expandableLimitedList()->placeholder('—'),
                TextColumn::make('customers_count')->label('Customers')->alignEnd(),
                TextColumn::make('open_amount')->label('Open pipeline')->formatStateUsing(fn ($state) => Crm::money((float) $state))->alignEnd()
                    ->description(fn (Territory $r) => $r->opportunities_count.' open deal(s)'),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('3xl')->using(fn (Territory $record, array $data) => Acc::orHalt(fn () => app(TerritoryService::class)->save($record, $data, Auth::user()))),
                DeleteAction::make()->modalDescription('Its customers and deals stay; they just have no territory until you choose one.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTerritories::route('/')];
    }
}
