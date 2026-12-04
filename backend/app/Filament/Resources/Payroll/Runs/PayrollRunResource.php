<?php

namespace App\Filament\Resources\Payroll\Runs;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Runs\Pages\ManagePayrollRuns;
use App\Filament\Resources\Payroll\Runs\Pages\ViewPayrollRun;
use App\Models\Accounting\Employee;
use App\Models\Accounting\PayrollRun;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → Payroll & HR → Payroll runs (weekly, fortnightly and monthly). */
class PayrollRunResource extends Resource
{
    protected static ?string $model = PayrollRun::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_GROUP;

    protected static ?string $navigationLabel = 'Payroll runs';

    protected static ?string $modelLabel = 'payroll run';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'payroll/runs';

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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('pay_date', 'desc')
            ->recordUrl(fn (PayrollRun $r) => static::getUrl('view', ['record' => $r]))
            ->columns([
                TextColumn::make('period')->label('Pay period')->formatStateUsing(fn ($state, PayrollRun $r) => $r->label())->weight('bold')
                    ->description(fn (PayrollRun $r) => Employee::FREQUENCIES[$r->frequency] ?? $r->frequency),
                TextColumn::make('pay_date')->date('d M Y')->sortable(),
                TextColumn::make('payslips_count')->counts('payslips')->label('People'),
                TextColumn::make('total_gross')->label('Gross')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('total_paye')->label('PAYE')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('total_net')->label('Net pay')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->weight('bold'),
                TextColumn::make('status')->state(fn (PayrollRun $r) => $r->status === 'finalised' ? ($r->salaries_paid_at ? 'Paid' : 'Finalised') : 'Draft')
                    ->badge()->color(fn ($state) => match ($state) { 'Paid' => 'success', 'Finalised' => 'info', default => 'warning' }),
            ])
            ->filters([SelectFilter::make('frequency')->options(Employee::FREQUENCIES), SelectFilter::make('status')->options(['draft' => 'Draft', 'finalised' => 'Finalised'])])
            ->recordActions([Action::make('open')->label('Open')->icon('heroicon-o-arrow-right')->url(fn (PayrollRun $r) => static::getUrl('view', ['record' => $r]))]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePayrollRuns::route('/'),
            'view' => ViewPayrollRun::route('/{record}'),
        ];
    }
}
