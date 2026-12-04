<?php

namespace App\Filament\Resources\Accounting\Contacts;

use App\Filament\Resources\Accounting\Contacts\Pages\ManageContacts;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Contact;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\Bill;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → Accounting → Customers & suppliers. Marketplace providers appear here automatically when money is posted for them. */
class ContactResource extends Resource
{
    protected static ?string $model = Contact::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Customers & suppliers';

    protected static ?string $modelLabel = 'contact';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'accounting/contacts';

    public static function canViewAny(): bool
    {
        return Acc::can('view');
    }

    public static function canCreate(): bool
    {
        return Acc::can('post');
    }

    public static function canEdit(Model $record): bool
    {
        return Acc::can('post');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                Select::make('type')->options(Contact::TYPES)->required()->default('customer'),
                TextInput::make('email')->email()->maxLength(255),
                TextInput::make('phone')->maxLength(40),
                TextInput::make('vat_number')->label('VAT number')->maxLength(30),
                TextInput::make('registration_number')->label('Company registration no.')->maxLength(40),
                Textarea::make('address')->rows(2)->columnSpanFull(),
                Textarea::make('notes')->rows(2)->columnSpanFull(),
                Toggle::make('is_active')->label('Active')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('bold')
                    ->description(fn (Contact $r) => $r->partyLabel() ? 'Marketplace '.strtolower($r->partyLabel()) : null),
                TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => Contact::TYPES[$state] ?? $state),
                TextColumn::make('email')->searchable()->toggleable(),
                TextColumn::make('phone')->toggleable(),
                TextColumn::make('receivable')->label('Owes us')->alignEnd()
                    ->state(fn (Contact $r) => round(Invoice::query()->where('contact_id', $r->id)->whereIn('status', ['approved', 'partial'])->get()->sum(fn ($d) => $d->balanceDue()), 2))
                    ->formatStateUsing(fn ($state) => $state ? Acc::money($state) : '—'),
                TextColumn::make('payable')->label('We owe')->alignEnd()
                    ->state(fn (Contact $r) => round(Bill::query()->where('contact_id', $r->id)->whereIn('status', ['approved', 'partial'])->get()->sum(fn ($d) => $d->balanceDue()), 2))
                    ->formatStateUsing(fn ($state) => $state ? Acc::money($state) : '—'),
            ])
            ->filters([
                SelectFilter::make('type')->options(Contact::TYPES),
                SelectFilter::make('party_type')->label('Marketplace provider')->options(\App\Services\Finance\Accounts::TYPES),
                TernaryFilter::make('is_active')->label('Active')->default(true),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('statement')->label('Statement')->icon('heroicon-o-document-text')
                    ->url(fn (Contact $r) => route('accounting.print.statement', ['contact' => $r->id]), shouldOpenInNewTab: true),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageContacts::route('/')];
    }
}
