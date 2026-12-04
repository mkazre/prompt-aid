<?php

namespace App\Filament\Resources\Accounting\Accounts;

use App\Filament\Pages\Accounting\AccountingReports;
use App\Filament\Resources\Accounting\Accounts\Pages\ManageAccounts;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Services\Accounting\Reports;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use UnitEnum;

/** Staff → Accounting → Chart of accounts. */
class AccountResource extends Resource
{
    protected static ?string $model = Account::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-list-bullet';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Chart of accounts';

    protected static ?string $modelLabel = 'account';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'accounting/accounts';

    /** @var array<int, float>|null */
    protected static ?array $balances = null;

    public static function canViewAny(): bool
    {
        return Acc::can('view');
    }

    public static function canCreate(): bool
    {
        return Acc::can('manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Acc::can('manage');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('code')->required()->maxLength(20)
                    ->rule(fn (?Model $record) => Rule::unique('acc_accounts', 'code')->ignore($record?->id)),
                TextInput::make('name')->required()->maxLength(255),
                Select::make('type')->options(Account::TYPES)->required()->live()
                    ->disabled(fn (?Model $record) => (bool) $record?->system_key || ($record && $record->lines()->exists()))
                    ->helperText(fn (?Model $record) => $record && ($record->system_key || $record->lines()->exists()) ? 'Fixed once the account is used by postings.' : null),
                Select::make('subtype')->label('Group')->required()
                    ->options(fn (Get $get) => collect(Account::SUBTYPES)->filter(fn ($s) => $s[0] === $get('type'))->map(fn ($s) => $s[1])->all())
                    ->disabled(fn (?Model $record) => (bool) $record?->system_key),
                TextInput::make('bank_account_number')->label('Bank account number')->maxLength(40)
                    ->visible(fn (Get $get) => $get('subtype') === 'bank'),
                TextInput::make('description')->maxLength(255)->columnSpanFull(),
            ]),
        ]);
    }

    public static function balanceOf(Account $a): float
    {
        if (static::$balances === null) {
            static::$balances = app(Reports::class)->movements(null, now()->toDateString())->all();
        }
        $dm = (float) (static::$balances[$a->id] ?? 0);

        return round($a->isDebitNormal() ? $dm : -$dm, 2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->paginated([50, 100, 'all'])->defaultPaginationPageOption(100)
            ->columns([
                TextColumn::make('code')->sortable()->searchable()->weight('bold'),
                TextColumn::make('name')->searchable()->wrap()
                    ->description(fn (Account $r) => $r->system_key ? 'Used by automatic postings' : null),
                TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => Account::TYPES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'asset' => 'info', 'liability' => 'warning', 'equity' => 'gray', 'income' => 'success', default => 'danger' }),
                TextColumn::make('subtype')->label('Group')->formatStateUsing(fn ($state) => Account::SUBTYPES[$state][1] ?? $state)->toggleable(),
                TextColumn::make('balance')->label('Balance today')->state(fn (Account $r) => static::balanceOf($r))
                    ->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('is_active')->label('Status')->badge()->formatStateUsing(fn ($state) => $state ? 'Active' : 'Archived')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('type')->options(Account::TYPES),
                TernaryFilter::make('is_active')->label('Active')->default(true),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('ledger')->label('View ledger')->icon('heroicon-o-book-open')
                        ->url(fn (Account $r) => AccountingReports::getUrl(['report' => 'ledger', 'account' => $r->id])),
                    EditAction::make(),
                    Action::make('archive')->label(fn (Account $r) => $r->is_active ? 'Archive' : 'Restore')->icon('heroicon-o-archive-box')
                        ->visible(fn (Account $r) => Acc::can('manage') && ! $r->system_key)
                        ->requiresConfirmation()
                        ->modalDescription(fn (Account $r) => $r->is_active ? 'Archived accounts keep their history but cannot be used for new postings.' : 'The account can be used again.')
                        ->action(fn (Account $record) => $record->update(['is_active' => ! $record->is_active])),
                    Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')
                        ->visible(fn (Account $r) => Acc::can('manage') && ! $r->system_key && ! $r->lines()->exists())
                        ->requiresConfirmation()->modalDescription('Only accounts that were never used can be deleted.')
                        ->action(fn (Account $record) => $record->delete()),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAccounts::route('/')];
    }
}
