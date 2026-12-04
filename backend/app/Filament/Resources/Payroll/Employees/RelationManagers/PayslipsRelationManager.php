<?php

namespace App\Filament\Resources\Payroll\Employees\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Payslip;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PayslipsRelationManager extends RelationManager
{
    protected static string $relationship = 'payslips';

    protected static ?string $title = 'Payslips';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('run')->orderByDesc(
                \App\Models\Accounting\PayrollRun::query()->select('pay_date')->whereColumn('acc_payroll_runs.id', 'acc_payslips.payroll_run_id')
            ))
            ->columns([
                TextColumn::make('run.period')->label('Period')->formatStateUsing(fn ($state, Payslip $r) => $r->run?->label())->weight('bold'),
                TextColumn::make('run.pay_date')->label('Paid')->date('d M Y'),
                TextColumn::make('gross')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('paye')->label('PAYE')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('net')->label('Net pay')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->weight('bold'),
                TextColumn::make('run.status')->label('Status')->badge()->color(fn ($state) => $state === 'finalised' ? 'success' : 'warning'),
            ])
            ->recordActions([
                Action::make('print')->label('Payslip')->icon('heroicon-o-printer')->url(fn (Payslip $r) => route('accounting.print.payslip', ['payslip' => $r->id]), shouldOpenInNewTab: true),
            ]);
    }
}
