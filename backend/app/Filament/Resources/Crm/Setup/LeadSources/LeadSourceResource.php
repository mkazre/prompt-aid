<?php

namespace App\Filament\Resources\Crm\Setup\LeadSources;

use App\Filament\Resources\Crm\Setup\LeadSources\Pages\ManageLeadSources;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadSource;
use App\Services\Crm\Crm;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → CRM setup → Lead sources. */
class LeadSourceResource extends Resource
{
    protected static ?string $model = LeadSource::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|UnitEnum|null $navigationGroup = Crm::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Lead sources';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'crm/setup/sources';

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
            Toggle::make('is_active')->label('Active')->default(true)->inline(false),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable(),
                TextColumn::make('leads')->label('Leads')->state(fn (LeadSource $r) => Lead::query()->where('source_id', $r->id)->count()),
                TextColumn::make('won')->label('Won')->state(fn (LeadSource $r) => Lead::query()->where('source_id', $r->id)->whereNotNull('contact_id')->count()),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->recordActions([EditAction::make()->modalWidth('3xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeadSources::route('/')];
    }
}
