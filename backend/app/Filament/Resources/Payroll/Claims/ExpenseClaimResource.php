<?php

namespace App\Filament\Resources\Payroll\Claims;

use App\Filament\Pages\SelfService\MyClaims;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Claims\Pages\ManageExpenseClaims;
use App\Filament\Support\HrActions;
use App\Models\Accounting\Employee;
use App\Models\Hr\ExpenseClaim;
use App\Services\Hr\ExpenseClaimService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → Payroll & HR → Expense claims: everyone's claims; approve, pay by bank, undo. */
class ExpenseClaimResource extends Resource
{
    protected static ?string $model = ExpenseClaim::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-refund';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_GROUP;

    protected static ?string $navigationLabel = 'Expense claims';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'payroll/expense-claims';

    public static function canViewAny(): bool
    {
        return Acc::can('hr');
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
        if (! static::canViewAny()) {
            return null;
        }
        $n = ExpenseClaim::query()->where('status', 'submitted')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'payrollInput.run']))
            ->defaultSort('id', 'desc')
            ->columns(HrActions::claimColumns())
            ->filters([
                SelectFilter::make('status')->options(ExpenseClaim::STATUSES),
                SelectFilter::make('employee_id')->label('Employee')->options(fn () => Employee::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->modalWidth('5xl')
                    ->visible(fn (ExpenseClaim $record) => in_array($record->status, ['draft', 'declined'], true))
                    ->fillForm(fn (ExpenseClaim $record) => MyClaims::fillFrom($record->load('lines')))
                    ->schema(fn (ExpenseClaim $record) => MyClaims::claimForm($record->employee?->user ?? false))
                    ->action(fn (ExpenseClaim $record, array $data) => Acc::orHalt(fn () => app(ExpenseClaimService::class)->save($record->employee, $data, $record), 'Claim saved')),
                Action::make('submit')->label('Submit')->icon('heroicon-o-paper-airplane')->color('success')->requiresConfirmation()
                    ->visible(fn (ExpenseClaim $record) => in_array($record->status, ['draft', 'declined'], true))
                    ->action(fn (ExpenseClaim $record) => Acc::orHalt(fn () => app(ExpenseClaimService::class)->submit($record), 'Claim submitted')),
                ...HrActions::claimActions(hr: true),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageExpenseClaims::route('/')];
    }
}
