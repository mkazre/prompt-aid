<?php

namespace App\Filament\Resources\Crm\Setup\ContractTypes;

use App\Filament\Resources\Crm\Setup\ContractTypes\Pages\ManageContractTypes;
use App\Models\Crm\Contract;
use App\Models\Crm\ContractType;
use App\Services\Crm\Crm;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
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

/** Staff → CRM setup → Contract types. */
class ContractTypeResource extends Resource
{
    protected static ?string $model = ContractType::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-duplicate';

    protected static string|UnitEnum|null $navigationGroup = Crm::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Contract types';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'crm/setup/contract-types';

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
            TextInput::make('name')->required()->maxLength(80)->unique(ignoreRecord: true),
            TextInput::make('default_months')->label('Usual term (months)')->numeric()->minValue(1)->maxValue(120)->helperText('Fills the end date, and is the auto-renew period. Blank = open-ended.'),
            Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            MarkdownEditor::make('template')->columnSpan(2)
                ->toolbarButtons([['bold', 'italic', 'link'], ['heading'], ['bulletList', 'orderedList', 'table'], ['undo', 'redo']])
                ->helperText('Placeholders: {company} {customer} {registration} {customer_address} {start_date} {end_date} {value} {today} {number}'),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable(),
                TextColumn::make('default_months')->label('Term')->formatStateUsing(fn ($state) => $state ? $state.' months' : '')->placeholder('Open-ended'),
                TextColumn::make('contracts')->label('Contracts')->state(fn (ContractType $r) => Contract::query()->where('type_id', $r->id)->count()),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->recordActions([EditAction::make()->modalWidth('5xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageContractTypes::route('/')];
    }
}
