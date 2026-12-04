<?php

namespace App\Filament\Pages\SelfService;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Payslip;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/** My workspace → Payslips: finalised payslips (view / download PDF) and tax certificates. */
class MyPayslips extends SelfServicePage implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $navigationLabel = 'Payslips & tax';

    protected static ?string $title = 'My payslips & tax certificates';

    protected static ?string $slug = 'me/payslips';

    protected static ?int $navigationSort = -90;

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Payslip::query()->where('employee_id', $this->me()->id)->whereHas('run', fn ($query) => $query->where('status', 'finalised'))->with('run'))
            ->defaultSort(fn ($query) => $query->orderByDesc(\App\Models\Accounting\PayrollRun::query()->select('pay_date')->whereColumn('acc_payroll_runs.id', 'acc_payslips.payroll_run_id')))
            ->columns([
                TextColumn::make('run.period')->label('Pay period')->formatStateUsing(fn ($state, Payslip $r) => $r->run->label())->weight('bold')
                    ->description(fn (Payslip $r) => 'Paid '.$r->run->pay_date->format('j M Y')),
                TextColumn::make('gross')->label('Gross')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('paye')->label('Tax (PAYE)')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('total_deductions')->label('Deductions')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('net')->label('Net pay')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->weight('bold')->color('primary'),
            ])
            ->recordActions([
                Action::make('view')->label('View')->icon('heroicon-o-eye')->url(fn (Payslip $r) => route('ess.payslip', ['payslip' => $r->id]), shouldOpenInNewTab: true),
                Action::make('pdf')->label('PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')->url(fn (Payslip $r) => route('ess.payslip-pdf', ['payslip' => $r->id])),
            ])
            ->emptyStateHeading('No payslips yet')->emptyStateDescription('Your payslips appear here once the payroll is finalised.');
    }

    public function intro(): ?Htmlable
    {
        $years = Payslip::query()->where('employee_id', $this->me()->id)->whereHas('run', fn ($query) => $query->where('status', 'finalised'))
            ->with('run')->get()->pluck('run.tax_year')->filter()->unique()->sortDesc()->values();
        if ($years->isEmpty()) {
            return null;
        }
        $links = $years->map(fn ($y) => '<a href="'.e(route('ess.certificate', ['year' => $y])).'" target="_blank" style="display:inline-block;padding:6px 12px;border:1px solid rgba(127,127,127,.25);border-radius:10px;font-weight:600;margin:0 6px 6px 0">IRP5 / IT3(a) '.e($y).'</a>')->implode('');

        return new HtmlString('<div style="border:1px solid rgba(127,127,127,.18);border-radius:14px;padding:12px 16px"><div style="font-weight:800;margin-bottom:8px">Tax certificates</div>'
            .$links.'<div style="font-size:12px;color:#6b7280;margin-top:4px">For your tax return. The current tax year\'s certificate is final only after the February payroll.</div></div>');
    }
}
