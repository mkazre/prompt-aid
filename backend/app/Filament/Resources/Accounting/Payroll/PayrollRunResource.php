<?php

namespace App\Filament\Resources\Accounting\Payroll;

use App\Filament\Resources\Accounting\Payroll\Pages\ManagePayrollRuns;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\PayrollRun;
use App\Services\Accounting\PayrollService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Staff → Accounting → Payroll: monthly runs (PAYE, UIF, SDL), payslips and EMP201 figures. */
class PayrollRunResource extends Resource
{
    protected static ?string $model = PayrollRun::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-currency-dollar';

    protected static string|UnitEnum|null $navigationGroup = Acc::GROUP;

    protected static ?string $navigationLabel = 'Payroll';

    protected static ?string $modelLabel = 'payroll run';

    protected static ?int $navigationSort = 16;

    protected static ?string $slug = 'accounting/payroll';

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

    public static function payslipsHtml(PayrollRun $run): HtmlString
    {
        $run->load('payslips.employee');
        $td = 'padding:6px 8px;border-bottom:1px solid rgba(127,127,127,.15);font-size:13px';
        $r = $td.';text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap';
        $html = '<table style="width:100%;border-collapse:collapse"><thead><tr>'
            .'<th style="'.$td.';text-align:left">Employee</th><th style="'.$r.'">Gross</th><th style="'.$r.'">PAYE</th><th style="'.$r.'">UIF</th><th style="'.$r.'">Other</th><th style="'.$r.'">Net pay</th><th style="'.$td.'"></th></tr></thead><tbody>';
        foreach ($run->payslips as $p) {
            $html .= '<tr><td style="'.$td.'">'.e($p->employee?->name).'</td><td style="'.$r.'">'.e(Acc::money($p->gross)).'</td><td style="'.$r.'">'.e(Acc::money($p->paye)).'</td>'
                .'<td style="'.$r.'">'.e(Acc::money($p->uif_employee)).'</td><td style="'.$r.'">'.e(Acc::money($p->retirement + $p->other_deductions)).'</td>'
                .'<td style="'.$r.';font-weight:700">'.e(Acc::money($p->net)).'</td>'
                .'<td style="'.$td.'"><a href="'.e(route('accounting.print.payslip', ['payslip' => $p->id])).'" target="_blank" style="color:#D0211C">Payslip</a></td></tr>';
        }
        $html .= '<tr><td style="'.$td.';font-weight:700">Total</td><td style="'.$r.';font-weight:700">'.e(Acc::money($run->total_gross)).'</td><td style="'.$r.';font-weight:700">'.e(Acc::money($run->total_paye)).'</td>'
            .'<td style="'.$r.'"></td><td style="'.$r.'"></td><td style="'.$r.';font-weight:700">'.e(Acc::money($run->total_net)).'</td><td></td></tr>';

        return new HtmlString($html.'</tbody></table>');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('period', 'desc')
            ->columns([
                TextColumn::make('period')->formatStateUsing(fn ($state) => \Carbon\Carbon::parse($state.'-01')->format('F Y'))->weight('bold'),
                TextColumn::make('pay_date')->date('d M Y'),
                TextColumn::make('payslips_count')->counts('payslips')->label('Employees'),
                TextColumn::make('total_gross')->label('Gross')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('total_paye')->label('PAYE')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('total_net')->label('Net pay')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'finalised' ? 'success' : 'warning'),
            ])
            ->recordActions([
                Action::make('payslips')->label('Payslips')->icon('heroicon-o-document-text')->button()->modalWidth('5xl')
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (PayrollRun $r) => static::payslipsHtml($r)),
                ActionGroup::make([
                    Action::make('recalculate')->label('Recalculate')->icon('heroicon-o-arrow-path')
                        ->visible(fn (PayrollRun $r) => $r->status === 'draft')
                        ->modalDescription('Rebuilds every payslip from the current employee details and SARS tables.')
                        ->schema([DatePicker::make('pay_date')->required()->native(false)])
                        ->fillForm(fn (PayrollRun $record) => ['pay_date' => $record->pay_date?->toDateString()])
                        ->action(fn (PayrollRun $record, array $data) => Acc::attempt(fn () => app(PayrollService::class)->calculate($record->period, $data['pay_date']), 'Recalculated')),
                    Action::make('finalise')->label('Finalise & post')->icon('heroicon-o-check-circle')->color('success')
                        ->visible(fn (PayrollRun $r) => $r->status === 'draft')
                        ->requiresConfirmation()
                        ->modalDescription('Posts salaries, PAYE, UIF and SDL to the books on the pay date. Then record the salary and SARS payments under Payments (money out against Net Salaries / PAYE / UIF / SDL payable).')
                        ->action(fn (PayrollRun $record) => Acc::attempt(fn () => app(PayrollService::class)->finalise($record, Auth::user()), 'Payroll finalised and posted')),
                    Action::make('emp201')->label('EMP201 figures')->icon('heroicon-o-building-office')
                        ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalContent(function (PayrollRun $r) {
                            $e = app(PayrollService::class)->emp201($r);

                            return new HtmlString('<div style="line-height:2;font-size:14px">Period <b>'.e($e['period']).'</b><br>PAYE <b>'.e(Acc::money($e['paye'])).'</b><br>UIF (employee + employer) <b>'.e(Acc::money($e['uif'])).'</b><br>SDL <b>'.e(Acc::money($e['sdl'])).'</b><br>Total payable to SARS <b style="font-size:1.15em">'.e(Acc::money($e['total'])).'</b><br>Due by <b>'.e(\Carbon\Carbon::parse($e['due_date'])->format('j M Y')).'</b><div style="color:#6b7280;font-size:12px;margin-top:6px">Submit on SARS eFiling; verify the figures before you submit.</div></div>');
                        }),
                    Action::make('printAll')->label('Print all payslips')->icon('heroicon-o-printer')
                        ->url(fn (PayrollRun $r) => route('accounting.print.payroll', ['run' => $r->id]), shouldOpenInNewTab: true),
                    Action::make('reopen')->label('Reopen')->icon('heroicon-o-lock-open')->color('warning')
                        ->visible(fn (PayrollRun $r) => $r->status === 'finalised' && Acc::can('manage'))
                        ->requiresConfirmation()->modalDescription('Voids the payroll posting so the run can be corrected and finalised again. Only do this before salaries were paid.')
                        ->action(fn (PayrollRun $record) => Acc::attempt(fn () => app(PayrollService::class)->reopen($record), 'Reopened')),
                    Action::make('delete')->label('Delete draft')->icon('heroicon-o-trash')->color('danger')
                        ->visible(fn (PayrollRun $r) => $r->status === 'draft')
                        ->requiresConfirmation()
                        ->action(fn (PayrollRun $record) => $record->delete()),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayrollRuns::route('/')];
    }
}
