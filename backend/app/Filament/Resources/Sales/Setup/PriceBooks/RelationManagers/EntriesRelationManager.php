<?php

namespace App\Filament\Resources\Sales\Setup\PriceBooks\RelationManagers;

use App\Models\Crm\Item;
use App\Models\Sales\PriceBookEntry;
use App\Services\Crm\Crm;
use App\Services\Sales\Sales;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/** Prices in this book, with an optional per-product discount limit for reps. */
class EntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'entries';

    protected static ?string $title = 'Prices';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            Select::make('item_id')->label('Product / service')->options(fn () => Item::options())->searchable()->required()->live()->columnSpanFull()
                ->unique(table: 'sales_price_book_entries', column: 'item_id', ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('price_book_id', $this->getOwnerRecord()->id))
                ->validationMessages(['unique' => 'This product is already in the book.'])
                ->afterStateUpdated(fn ($state, $set) => $set('unit_price', Item::query()->whereKey($state)->value('unit_price'))),
            TextInput::make('unit_price')->label('Price (excl. VAT)')->numeric()->prefix('R')->minValue(0)->required(),
            TextInput::make('max_discount')->label('Rep discount limit')->numeric()->suffix('%')->minValue(0)->maxValue(100)
                ->placeholder(fn () => 'Settings ('.rtrim(rtrim(number_format(Sales::repLimit(), 2), '0'), '.').'%)')
                ->helperText('Leave blank to use the limit in Sales settings.'),
            Toggle::make('is_active')->label('Active')->default(true),
        ])]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with('item'))
            ->columns([
                TextColumn::make('item.name')->label('Product / service')->weight('bold')->searchable()->description(fn (PriceBookEntry $r) => $r->item?->group),
                TextColumn::make('item.unit_price')->label('Catalogue')->formatStateUsing(fn ($state) => Crm::money($state))->alignEnd()->color('gray'),
                TextColumn::make('unit_price')->label('Book price')->formatStateUsing(fn ($state) => Crm::money($state))->alignEnd()->weight('bold')->sortable(),
                TextColumn::make('max_discount')->label('Rep limit')->formatStateUsing(fn ($state) => $state === null ? '' : rtrim(rtrim(number_format((float) $state, 2), '0'), '.').'%')
                    ->placeholder('Settings')->alignEnd(),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->headerActions([
                CreateAction::make()->label('Add price')->modalWidth('2xl'),
                Action::make('fill')->label('Add every product at catalogue price')->icon('heroicon-o-squares-plus')->color('gray')->requiresConfirmation()
                    ->modalDescription('Adds the products that are not in this book yet, at their catalogue price. Then change the prices you need.')
                    ->action(function () {
                        $book = $this->getOwnerRecord();
                        $have = $book->entries()->pluck('item_id')->all();
                        $n = 0;
                        Item::query()->where('is_active', true)->whereNotIn('id', $have)->get()->each(function (Item $i) use ($book, &$n) {
                            $book->entries()->create(['item_id' => $i->id, 'unit_price' => $i->unit_price, 'is_active' => true]);
                            $n++;
                        });
                        Notification::make()->success()->title($n ? $n.' product(s) added' : 'Every product is already in the book')->send();
                    }),
            ])
            ->recordActions([EditAction::make()->modalWidth('2xl'), DeleteAction::make()]);
    }
}
