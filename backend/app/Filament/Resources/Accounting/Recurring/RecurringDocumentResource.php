<?php

namespace App\Filament\Resources\Accounting\Recurring;

use App\Filament\Resources\Accounting\Recurring\Pages\ManageRecurringDocuments;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Accounting\RecurringDocument;
use App\Models\Accounting\TaxRate;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → Accounting → Recurring invoices & bills (rent, hosting, retainers…), raised automatically on their day. */
class RecurringDocumentResource extends Resource
{
    protected static ?string $model = RecurringDocument::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Recurring';

    protected static ?string $modelLabel = 'recurring invoice / bill';

    protected static ?string $pluralModelLabel = 'recurring invoices & bills';

    protected static ?int $navigationSort = 13;

    protected static ?string $slug = 'accounting/recurring';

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
        return Acc::can('post');
    }

    public static function form(Schema $schema): Schema
    {
        $vat = AccountingSetting::current()->vat_registered;

        return $schema->components([
            Grid::make(4)->schema([
                ToggleButtons::make('kind')->options(['invoice' => 'Invoice (we bill)', 'bill' => 'Bill (we pay)'])->inline()->required()->default('bill')->live()->columnSpan(2),
                Select::make('contact_id')->label('Customer / supplier')->options(fn () => Contact::options())->searchable()->required()->columnSpan(2),
                Select::make('frequency')->options(RecurringDocument::FREQUENCIES)->required()->default('monthly'),
                TextInput::make('day_of_month')->label('Day of month')->numeric()->minValue(1)->maxValue(28)->default(1)->required(),
                TextInput::make('due_days')->label('Due after (days)')->numeric()->minValue(0)->maxValue(120)->default(30)->required(),
                TextInput::make('reference')->maxLength(100)->helperText('The month is added, e.g. "Hosting Dec 2026"'),
                DatePicker::make('next_run_on')->label('Next one on')->required()->default(now()->addMonthNoOverflow()->startOfMonth()->toDateString())->native(false),
                DatePicker::make('ends_on')->label('Stop after')->native(false),
                Toggle::make('auto_approve')->label('Approve & post automatically')->default(true),
                Toggle::make('is_active')->label('Active')->default(true),
            ]),
            Repeater::make('lines')->required()->minItems(1)->defaultItems(1)->addActionLabel('Add line')
                ->schema([
                    Grid::make(12)->schema([
                        Select::make('account_id')->label('Account')->required()->searchable()
                            ->options(fn (Get $get) => $get('../../kind') === 'invoice' ? Account::options(['income', 'liability']) : Account::options(['expense', 'asset', 'liability']))
                            ->columnSpan(3),
                        TextInput::make('description')->required()->maxLength(255)->columnSpan($vat ? 4 : 5),
                        TextInput::make('quantity')->numeric()->required()->default(1)->minValue(0.01)->columnSpan(1),
                        TextInput::make('unit_price')->label('Unit price (excl. VAT)')->numeric()->required()->columnSpan($vat ? 2 : 3),
                        Select::make('tax_rate_id')->label('VAT')->options(fn () => TaxRate::options())->default(fn () => TaxRate::defaultId())->visible($vat)->columnSpan(2),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('next_run_on')
            ->columns([
                TextColumn::make('kind')->badge()->formatStateUsing(fn ($state) => $state === 'bill' ? 'Bill' : 'Invoice')
                    ->color(fn ($state) => $state === 'bill' ? 'warning' : 'info'),
                TextColumn::make('contact.name')->label('Contact')->searchable(),
                TextColumn::make('reference')->limit(30),
                TextColumn::make('frequency')->formatStateUsing(fn ($state) => RecurringDocument::FREQUENCIES[$state] ?? $state),
                TextColumn::make('amount')->label('Amount (excl. VAT)')->state(fn (RecurringDocument $r) => $r->amount())->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('next_run_on')->label('Next')->date('d M Y')->sortable(),
                IconColumn::make('auto_approve')->label('Auto-post')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([EditAction::make()->modalWidth('6xl'), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRecurringDocuments::route('/')];
    }
}
