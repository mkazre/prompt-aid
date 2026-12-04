<?php

namespace App\Filament\Resources\Payroll\Employees\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Employee;
use App\Models\Hr\SalaryChange;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SalaryHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'salaryHistory';

    protected static ?string $title = 'Salary history';

    public function table(Table $table): Table
    {
        return $table->defaultSort('effective_date', 'desc')
            ->columns([
                TextColumn::make('effective_date')->label('From')->date('d M Y')->weight('bold'),
                TextColumn::make('reason'),
                TextColumn::make('old_amount')->label('Was')->formatStateUsing(fn ($state) => $state === null ? '—' : Acc::money($state))->alignEnd(),
                TextColumn::make('new_amount')->label('Now')->formatStateUsing(fn ($state, SalaryChange $r) => Acc::money($state).match ($r->pay_basis) { 'hourly' => ' /h', 'daily' => ' /day', default => '' })->alignEnd(),
                TextColumn::make('change')->label('Change')->state(fn (SalaryChange $r) => $r->old_amount > 0 ? round(($r->new_amount - $r->old_amount) / $r->old_amount * 100, 1).'%' : '—')->alignEnd(),
                TextColumn::make('changer.name')->label('By')->placeholder('—')->toggleable(),
                TextColumn::make('notes')->toggleable()->wrap(),
            ])
            ->headerActions([
                Action::make('increase')->label('Record a pay change')->icon('heroicon-o-arrow-trending-up')->modalWidth('2xl')
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('amount')->label('New rate')->numeric()->required()->minValue(0)->prefix('R')
                            ->default(fn () => $this->getOwnerRecord()->rateAmount()),
                        DatePicker::make('date')->label('Effective from')->required()->native(false)->default(now()->toDateString()),
                        Select::make('reason')->options(SalaryChange::REASONS)->required()->default('Annual increase'),
                        TextInput::make('notes')->maxLength(255),
                    ])])
                    ->action(function (array $data) {
                        /** @var Employee $e */
                        $e = $this->getOwnerRecord();
                        $col = ['hourly' => 'hourly_rate', 'daily' => 'daily_rate'][$e->pay_basis] ?? 'basic_salary';
                        if (round((float) $e->{$col}, 2) === round((float) $data['amount'], 2)) {
                            Notification::make()->title('That is the current rate — nothing changed')->warning()->send();

                            return;
                        }
                        $e->salaryChangeReason = $data['reason'];
                        $e->salaryChangeDate = $data['date'];
                        $e->update([$col => $data['amount']]);
                        if ($data['notes'] ?? null) {
                            $e->salaryHistory()->first()?->update(['notes' => $data['notes']]);
                        }
                        Notification::make()->title('Pay changed — applies from the next payroll run')->success()->send();
                    }),
            ]);
    }
}
