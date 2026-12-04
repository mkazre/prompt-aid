<?php

namespace App\Filament\Resources\Accounting\Journals;

use App\Filament\Resources\Accounting\Journals\Pages\ManageJournals;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\Bill;
use App\Models\Accounting\Contact;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\Payment;
use App\Models\Accounting\PayrollRun;
use App\Services\Accounting\Ledger;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Staff → Accounting → Journals: every posting in the books, plus manual journals (accruals, depreciation, opening balances). */
class JournalResource extends Resource
{
    protected static ?string $model = JournalEntry::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Journals';

    protected static ?string $modelLabel = 'journal';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'accounting/journals';

    public const SOURCES = [
        'manual' => 'Manual journals', JournalEntry::SOURCE_PLATFORM => 'Platform (marketplace)', JournalEntry::SOURCE_PAYOUT => 'Provider payouts',
        Invoice::class => 'Invoices', Bill::class => 'Bills', Payment::class => 'Payments', PayrollRun::class => 'Payroll',
        \App\Models\Accounting\CreditNote::class => 'Credit notes', JournalEntry::SOURCE_TRANSFER => 'Bank transfers', JournalEntry::SOURCE_DEPRECIATION => 'Depreciation',
        \App\Models\Accounting\FixedAsset::class => 'Fixed assets', JournalEntry::SOURCE_OPENING => 'Opening balances', JournalEntry::SOURCE_YEAR_END => 'Year-end close',
    ];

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
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()->label('New journal')->modalWidth('6xl')
            ->schema([
                Grid::make(3)->schema([
                    DatePicker::make('date')->required()->default(now()->toDateString())->native(false)->displayFormat('d M Y'),
                    TextInput::make('reference')->maxLength(255),
                    TextInput::make('memo')->label('Narration')->required()->maxLength(255),
                ]),
                Repeater::make('lines')->required()->minItems(2)->defaultItems(2)->addActionLabel('Add line')->live()
                    ->schema([
                        Grid::make(12)->schema([
                            Select::make('account_id')->label('Account')->required()->searchable()->options(fn () => Account::options())->columnSpan(3),
                            Select::make('contact_id')->label('Contact')->searchable()->options(fn () => Contact::options())->columnSpan(2),
                            TextInput::make('description')->maxLength(255)->columnSpan(\App\Models\Accounting\CostCentre::query()->where('is_active', true)->exists() ? 1 : 3),
                            Select::make('cost_centre_id')->label('Cost centre')->options(fn () => \App\Models\Accounting\CostCentre::options())
                                ->visible(fn () => \App\Models\Accounting\CostCentre::query()->where('is_active', true)->exists())->columnSpan(2),
                            TextInput::make('debit')->numeric()->minValue(0)->live(onBlur: true)->columnSpan(2),
                            TextInput::make('credit')->numeric()->minValue(0)->live(onBlur: true)->columnSpan(2),
                        ]),
                    ]),
                Placeholder::make('balance')->hiddenLabel()->content(function (Get $get) {
                    $rows = collect((array) $get('lines'));
                    $dr = round($rows->sum(fn ($r) => (float) ($r['debit'] ?? 0)), 2);
                    $cr = round($rows->sum(fn ($r) => (float) ($r['credit'] ?? 0)), 2);
                    $ok = abs($dr - $cr) < 0.005 && $dr > 0;

                    return new HtmlString('<div style="text-align:right">Debits <b>'.e(Acc::money($dr)).'</b> &nbsp; Credits <b>'.e(Acc::money($cr)).'</b> &nbsp; '
                        .($ok ? '<b style="color:#1F7A4C">Balanced</b>' : '<b style="color:#C8102E">Out by '.e(Acc::money(abs($dr - $cr))).'</b>').'</div>');
                }),
            ])
            ->using(fn (array $data) => Acc::orHalt(fn () => app(Ledger::class)->post(
                ['date' => $data['date'], 'reference' => $data['reference'] ?? null, 'memo' => $data['memo']],
                array_values($data['lines'] ?? []), null, Auth::user()
            )))
            ->successNotificationTitle('Journal posted');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('lines'))
            ->columns([
                TextColumn::make('number')->label('No.')->searchable()->weight('bold'),
                TextColumn::make('date')->date('d M Y')->sortable(),
                TextColumn::make('source')->label('Source')->state(fn (JournalEntry $r) => $r->sourceLabel())->badge()->color('gray'),
                TextColumn::make('reference')->searchable()->limit(25)->toggleable(),
                TextColumn::make('memo')->label('Narration')->searchable()->wrap()->limit(80),
                TextColumn::make('total')->label('Amount')->state(fn (JournalEntry $r) => $r->total())->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'void' ? 'gray' : 'success'),
            ])
            ->filters([
                SelectFilter::make('source')->label('Source')->options(self::SOURCES)
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'manual' => $query->whereNull('source_type'),
                        default => $query->where('source_type', $data['value']),
                    }),
                SelectFilter::make('status')->options(['posted' => 'Posted', 'void' => 'Void'])->default('posted'),
                Filter::make('account')->schema([Select::make('account_id')->label('Touches account')->searchable()->options(fn () => Account::options(activeOnly: false))])
                    ->query(fn (Builder $query, array $data) => ! empty($data['account_id'])
                        ? $query->whereHas('lines', fn ($l) => $l->where('account_id', $data['account_id'])) : $query),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('view')->label('View')->icon('heroicon-o-eye')->modalWidth('5xl')
                        ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalContent(fn (JournalEntry $r) => view('filament.accounting.journal', ['entry' => $r->load('lines.account', 'lines.contact')])),
                    Action::make('reverse')->label('Reverse')->icon('heroicon-o-arrow-uturn-left')
                        ->visible(fn (JournalEntry $r) => Acc::can('post') && $r->isManual() && $r->status === 'posted' && ! $r->reverses_id)
                        ->schema([DatePicker::make('date')->label('Reversal date')->required()->default(now()->toDateString())->native(false)])
                        ->modalDescription('Posts the mirror image on the date you choose (e.g. reversing an accrual at the start of next month).')
                        ->action(fn (JournalEntry $record, array $data) => Acc::attempt(fn () => app(Ledger::class)->reverse($record, $data['date'], Auth::user()), 'Reversal posted')),
                    Action::make('void')->label('Void')->icon('heroicon-o-no-symbol')->color('danger')
                        ->visible(fn (JournalEntry $r) => Acc::can('post') && $r->isManual() && $r->status === 'posted')
                        ->requiresConfirmation()->modalDescription('The journal drops out of every balance and report but stays in the audit trail.')
                        ->action(fn (JournalEntry $record) => Acc::attempt(fn () => app(Ledger::class)->void($record), 'Journal voided')),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageJournals::route('/')];
    }
}
