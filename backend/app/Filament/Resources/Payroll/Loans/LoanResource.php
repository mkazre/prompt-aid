<?php

namespace App\Filament\Resources\Payroll\Loans;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Loans\Pages\ManageLoans;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Models\Hr\Loan;
use App\Services\Payroll\LoanService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use UnitEnum;

class LoanResource extends Resource
{
    protected static ?string $model = Loan::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_GROUP;

    protected static ?string $navigationLabel = 'Loans & advances';

    protected static ?string $modelLabel = 'loan';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'payroll/loans';

    public static function canViewAny(): bool
    {
        return Acc::can('payroll');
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

    public static function issueForm(?int $employeeId = null): array
    {
        return [Grid::make(2)->schema([
            Select::make('employee_id')->label('Employee')->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                ->searchable()->required()->default($employeeId)->hidden($employeeId !== null),
            Select::make('kind')->options(Loan::KINDS)->required()->default('loan'),
            TextInput::make('principal')->label('Amount')->numeric()->required()->minValue(1)->prefix('R'),
            TextInput::make('instalment')->label('Deduct per pay period')->numeric()->required()->minValue(1)->prefix('R'),
            TextInput::make('interest_rate')->label('Interest charged (% a year)')->numeric()->default(0)->minValue(0)->suffix('%'),
            DatePicker::make('issued_on')->required()->default(now()->toDateString())->native(false),
            DatePicker::make('first_deduction_on')->label('First deduction (pay period containing)')->native(false),
            Select::make('bank_account_id')->label('Paid out from (posts to the books)')->options(fn () => Account::options(['asset'], true, ['bank']))
                ->default(fn () => AccountingSetting::current()->default_bank_account_id)->placeholder('Not paid from the bank (e.g. already captured)'),
            TextInput::make('description')->label('Purpose / reference')->maxLength(255)->columnSpanFull(),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('issued_on', 'desc')
            ->columns([
                TextColumn::make('employee.name')->searchable()->weight('bold')->description(fn (Loan $r) => $r->description),
                TextColumn::make('kind')->formatStateUsing(fn ($state) => Loan::KINDS[$state] ?? $state)->badge()->color('gray'),
                TextColumn::make('issued_on')->date('d M Y'),
                TextColumn::make('principal')->label('Amount')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('instalment')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('balance')->label('Balance')->state(fn (Loan $r) => $r->balance())->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->weight('bold'),
                TextColumn::make('status')->formatStateUsing(fn ($state) => Loan::STATUSES[$state] ?? $state)->badge()
                    ->color(fn ($state) => match ($state) { 'active' => 'warning', 'settled' => 'success', default => 'gray' }),
            ])
            ->filters([SelectFilter::make('status')->options(Loan::STATUSES)->default('active')])
            ->recordActions([
                Action::make('statement')->label('Statement')->icon('heroicon-o-document-text')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (Loan $record) => static::statementHtml($record)),
                ActionGroup::make([
                    Action::make('instalment')->label('Change instalment')->icon('heroicon-o-pencil')->visible(fn (Loan $r) => $r->status === 'active')
                        ->schema([TextInput::make('instalment')->numeric()->required()->minValue(1)->prefix('R')])
                        ->fillForm(fn (Loan $record) => ['instalment' => $record->instalment])
                        ->action(fn (Loan $record, array $data) => $record->update(['instalment' => $data['instalment']])),
                    Action::make('writeOff')->label('Write off balance')->icon('heroicon-o-x-circle')->color('danger')->visible(fn (Loan $r) => $r->status === 'active')
                        ->requiresConfirmation()->modalDescription('Stops recoveries and writes off what is still owed. A loan forgiven is taxable for the employee — add it as a fringe benefit on their next payslip if it applies.')
                        ->schema([DatePicker::make('date')->required()->default(now()->toDateString())->native(false)])
                        ->action(fn (Loan $record, array $data) => Acc::attempt(fn () => app(LoanService::class)->writeOff($record, $data['date'], Auth::user()), 'Written off')),
                ]),
            ]);
    }

    public static function statementHtml(Loan $loan): HtmlString
    {
        $td = 'padding:6px 8px;border-bottom:1px solid rgba(127,127,127,.15);font-size:13px';
        $r = $td.';text-align:right;font-variant-numeric:tabular-nums';
        $h = '<table style="width:100%;border-collapse:collapse"><thead><tr><th style="'.$td.';text-align:left">Date</th><th style="'.$td.';text-align:left">Detail</th><th style="'.$r.'">Amount</th><th style="'.$r.'">Balance</th></tr></thead><tbody>';
        foreach (app(LoanService::class)->statement($loan) as $row) {
            $h .= '<tr><td style="'.$td.'">'.e(\Carbon\Carbon::parse($row['date'])->format('d M Y')).'</td><td style="'.$td.'">'.e($row['description']).'</td><td style="'.$r.'">'.e(Acc::money($row['amount'])).'</td><td style="'.$r.';font-weight:700">'.e(Acc::money($row['balance'])).'</td></tr>';
        }

        return new HtmlString($h.'</tbody></table>');
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoans::route('/')];
    }
}
