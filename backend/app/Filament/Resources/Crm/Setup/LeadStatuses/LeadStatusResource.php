<?php

namespace App\Filament\Resources\Crm\Setup\LeadStatuses;

use App\Filament\Resources\Crm\Setup\LeadStatuses\Pages\ManageLeadStatuses;
use App\Models\Crm\LeadStatus;
use App\Services\Crm\Crm;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → CRM setup → Lead stages. */
class LeadStatusResource extends Resource
{
    protected static ?string $model = LeadStatus::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static string|UnitEnum|null $navigationGroup = Crm::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Lead stages';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'crm/setup/stages';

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
            TextInput::make('name')->required()->maxLength(60)->unique(ignoreRecord: true),
            ColorPicker::make('color')->required()->default('#257de0'),
            TextInput::make('sort')->label('Order')->numeric()->minValue(0)->maxValue(999)->required()->default(fn () => (int) LeadStatus::query()->max('sort') + 10),
            Toggle::make('is_active')->label('Active')->default(true)->inline(false),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->reorderable('sort')
            ->columns([
                ColorColumn::make('color')->label(''),
                TextColumn::make('name')->weight('bold')->searchable(),
                TextColumn::make('leads_count')->counts(['leads' => fn ($query) => $query->where('is_lost', false)->whereNull('contact_id')])->label('Open leads'),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->recordActions([EditAction::make()->modalWidth('3xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeadStatuses::route('/')];
    }
}
