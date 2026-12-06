<?php

namespace App\Filament\Resources\Sales\Setup\PriceBooks;

use App\Filament\Resources\Sales\Setup\PriceBooks\Pages\CreatePriceBook;
use App\Filament\Resources\Sales\Setup\PriceBooks\Pages\EditPriceBook;
use App\Filament\Resources\Sales\Setup\PriceBooks\Pages\ListPriceBooks;
use App\Models\Sales\PriceBook;
use App\Services\Crm\Crm;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → Sales setup → Price books: what each kind of customer pays, and how much discount a rep may give. */
class PriceBookResource extends Resource
{
    protected static ?string $model = PriceBook::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static string|UnitEnum|null $navigationGroup = Sales::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Price books';

    protected static ?string $modelLabel = 'price book';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'sales/setup/price-books';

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
        return Sales::can('setup') && ! $record->is_default && ! \App\Models\Sales\Opportunity::query()->where('price_book_id', $record->id)->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Section::make()->columns(2)->schema([
            TextInput::make('name')->required()->maxLength(80)->unique(ignoreRecord: true)->placeholder('e.g. Pharmacy pricing'),
            Select::make('segment')->label('Used by default for')->options(Crm::SEGMENTS)->placeholder('No particular kind of customer')
                ->helperText('New deals with this kind of customer start on this book.'),
            Textarea::make('description')->rows(2)->maxLength(1000)->columnSpanFull(),
            Toggle::make('is_default')->label('Default book')->helperText('Used when no book matches the customer. Only one book is the default.'),
            Toggle::make('is_active')->label('Active')->default(true),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight('bold')->description(fn (PriceBook $r) => $r->description),
                TextColumn::make('segment')->label('Default for')->formatStateUsing(fn ($state) => Crm::SEGMENTS[$state] ?? $state)->placeholder('—'),
                TextColumn::make('entries_count')->counts('entries')->label('Prices')->alignEnd(),
                IconColumn::make('is_default')->boolean()->label('Default'),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->recordActions([EditAction::make()->label('Open')]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\EntriesRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListPriceBooks::route('/'), 'create' => CreatePriceBook::route('/create'), 'edit' => EditPriceBook::route('/{record}')];
    }
}
