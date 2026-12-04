<?php

namespace App\Filament\Resources\Accounting\Banking;

use App\Filament\Resources\Accounting\Banking\Pages\ManageBanking;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\BankTransaction;
use App\Models\Accounting\Contact;
use App\Models\Accounting\TaxRate;
use App\Services\Accounting\BankService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Accounting → Banking: imported bank / gateway statements, matching and reconciliation. */
class BankTransactionResource extends Resource
{
    protected static ?string $model = BankTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Banking';

    protected static ?string $modelLabel = 'statement line';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'accounting/banking';

    public static function canViewAny(): bool
    {
        return Acc::can('view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! Acc::can('view')) {
            return null;
        }
        $n = BankTransaction::query()->where('status', 'unmatched')->count();

        return $n ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['bankAccount', 'journal']))
            ->columns([
                TextColumn::make('date')->date('d M Y')->sortable(),
                TextColumn::make('bankAccount.name')->label('Account')->toggleable(),
                TextColumn::make('description')->searchable()->wrap()
                    ->description(fn (BankTransaction $r) => $r->journal ? 'Matched to '.$r->journal->number.($r->journal->memo ? ' · '.$r->journal->memo : '') : null),
                TextColumn::make('reference')->searchable()->toggleable(),
                TextColumn::make('amount')->alignEnd()->sortable()->formatStateUsing(fn ($state) => Acc::money($state))
                    ->color(fn ($state) => $state < 0 ? 'danger' : 'success'),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => BankTransaction::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'unmatched' => 'warning', 'matched' => 'info', 'reconciled' => 'success', default => 'gray' }),
            ])
            ->filters([
                SelectFilter::make('bank_account_id')->label('Account')->options(fn () => Account::options(subtypes: ['bank'], activeOnly: false)),
                SelectFilter::make('status')->options(BankTransaction::STATUSES)->default('unmatched'),
            ])
            ->recordActions([
                Action::make('match')->label('Match')->icon('heroicon-o-link')->color('primary')->button()
                    ->visible(fn (BankTransaction $r) => Acc::can('post') && $r->status === 'unmatched')
                    ->modalHeading(fn (BankTransaction $r) => 'Match '.Acc::money($r->amount).' · '.$r->description)
                    ->schema(function (BankTransaction $record) {
                        $suggest = collect(app(BankService::class)->suggestions($record));
                        $options = $suggest->mapWithKeys(fn ($s) => [($s['type'] === 'journal' ? 'journal:'.$s['journal_entry_id'] : $s['type'].':'.$s['id'])
                            => ($s['type'] === 'journal' ? 'Already in the books: ' : ($s['type'] === 'invoice' ? 'Pays invoice ' : 'Pays bill ')).$s['label'].' ('.$s['date'].')'])->all();

                        return [
                            Radio::make('choice')->label($options ? 'Suggested matches' : 'No exact match found — code it to an account below')
                                ->options($options + ['code' => 'Code it to an account (bank charges, income, transfer…)'])
                                ->default($options ? array_key_first($options) : 'code')->required()->live(),
                            Grid::make(2)->visible(fn ($get) => $get('choice') === 'code')->schema([
                                Select::make('account_id')->label('Account')->searchable()->options(fn () => Account::options())
                                    ->required(fn ($get) => $get('choice') === 'code'),
                                Select::make('contact_id')->label('Contact')->searchable()->options(fn () => Contact::options()),
                                TextInput::make('description')->default($record->description)->maxLength(255),
                                Select::make('tax_rate_id')->label('VAT')->options(fn () => TaxRate::options())->default(fn () => TaxRate::defaultId())
                                    ->visible(fn () => AccountingSetting::current()->vat_registered),
                            ]),
                        ];
                    })
                    ->action(function (BankTransaction $record, array $data) {
                        $svc = app(BankService::class);
                        $choice = (string) ($data['choice'] ?? 'code');
                        Acc::orHalt(function () use ($svc, $record, $data, $choice) {
                            if (str_starts_with($choice, 'journal:')) {
                                return $svc->match($record, (int) substr($choice, 8));
                            }
                            if (str_starts_with($choice, 'invoice:') || str_starts_with($choice, 'bill:')) {
                                return $svc->create($record, ['document_id' => (int) explode(':', $choice)[1]], Auth::user());
                            }

                            return $svc->create($record, ['account_id' => $data['account_id'] ?? null, 'contact_id' => $data['contact_id'] ?? null,
                                'description' => $data['description'] ?? null, 'tax_rate_id' => $data['tax_rate_id'] ?? null], Auth::user());
                        }, 'Matched');
                    }),
                ActionGroup::make([
                    Action::make('posting')->label('View posting')->icon('heroicon-o-eye')
                        ->visible(fn (BankTransaction $r) => (bool) $r->journal_entry_id)
                        ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalContent(fn (BankTransaction $r) => view('filament.accounting.journal', ['entry' => $r->journal?->load('lines.account', 'lines.contact')])),
                    Action::make('unmatch')->label('Unmatch')->icon('heroicon-o-link-slash')
                        ->visible(fn (BankTransaction $r) => Acc::can('post') && $r->status === 'matched')
                        ->requiresConfirmation()->modalDescription('The line goes back to unmatched. The posting itself stays in the books (void it under Payments if it was wrong).')
                        ->action(fn (BankTransaction $record) => Acc::attempt(fn () => app(BankService::class)->unmatch($record), 'Unmatched')),
                    Action::make('ignore')->label('Ignore')->icon('heroicon-o-eye-slash')
                        ->visible(fn (BankTransaction $r) => Acc::can('post') && $r->status === 'unmatched')
                        ->requiresConfirmation()->modalDescription('For duplicates or lines already captured another way. Ignored lines are not posted.')
                        ->action(fn (BankTransaction $record) => Acc::attempt(fn () => app(BankService::class)->ignore($record), 'Ignored')),
                    Action::make('restore')->label('Back to unmatched')->icon('heroicon-o-arrow-uturn-left')
                        ->visible(fn (BankTransaction $r) => Acc::can('post') && $r->status === 'ignored')
                        ->action(fn (BankTransaction $record) => $record->update(['status' => 'unmatched'])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBanking::route('/')];
    }
}
