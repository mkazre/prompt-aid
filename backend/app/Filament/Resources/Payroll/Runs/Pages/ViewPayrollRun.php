<?php

namespace App\Filament\Resources\Payroll\Runs\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Employees\EmployeeResource;
use App\Filament\Resources\Payroll\Runs\PayrollRunResource;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\PayItem;
use App\Models\Accounting\PayrollInput;
use App\Models\Accounting\PayrollRun;
use App\Models\Accounting\Payslip;
use App\Services\Accounting\PayrollService;
use App\Services\Payroll\PayslipMailer;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/** One payroll run: summary, review warnings, per-employee inputs, payslips, finalise / pay / bank file. */
class ViewPayrollRun extends ResourcePage implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = PayrollRunResource::class;

    protected string $view = 'filament.pages.payroll.run';

    public function mount(int|string $record): void
    {
        abort_unless(Acc::can('payroll'), 403);
        $this->record = $this->resolveRecord($record);
    }

    public function getRecord(): PayrollRun
    {
        return $this->record;
    }

    public function getTitle(): string
    {
        return 'Payroll · '.$this->getRecord()->label();
    }

    public function getSubheading(): ?string
    {
        $r = $this->getRecord();

        return ucfirst($r->frequency).' · '.$r->period_start?->format('j M').' – '.$r->period_end?->format('j M Y').' · paid '.$r->pay_date->format('j M Y').' · tax year '.$r->tax_year;
    }

    protected function svc(): PayrollService
    {
        return app(PayrollService::class);
    }

    private function refreshRun(): void
    {
        $this->record = $this->getRecord()->fresh();
    }

    protected function getHeaderActions(): array
    {
        $run = fn () => $this->getRecord();
        $draft = fn () => $run()->status === 'draft';

        return [
            Action::make('finalise')->label('Finalise & post')->icon('heroicon-o-check-circle')->color('success')->visible($draft)
                ->requiresConfirmation()
                ->modalDescription(fn () => 'Posts '.Acc::money($run()->total_gross).' gross pay, PAYE, UIF, SDL and deductions to the books on '.$run()->pay_date->format('j M Y')
                    .' and locks the payslips. Leavers in this run come off the payroll.')
                ->action(function () {
                    Acc::attempt(fn () => $this->svc()->finalise($this->getRecord(), Auth::user()), 'Payroll finalised and posted');
                    $this->refreshRun();
                }),
            Action::make('recalculate')->label('Recalculate')->icon('heroicon-o-arrow-path')->color('gray')->visible($draft)
                ->modalDescription('Rebuilds every payslip from the current employee details, pay items, loans, inputs and SARS tables.')
                ->schema([DatePicker::make('pay_date')->required()->native(false)])
                ->fillForm(fn () => ['pay_date' => $run()->pay_date->toDateString()])
                ->action(function (array $data) {
                    $r = $this->getRecord();
                    Acc::attempt(fn () => $this->svc()->calculate($r->frequency === 'monthly' ? $r->period : $r->period_start->toDateString(), $data['pay_date'], $r->frequency), 'Recalculated');
                    $this->refreshRun();
                }),
            Action::make('pay')->label('Record salary payment')->icon('heroicon-o-banknotes')
                ->visible(fn () => $run()->status === 'finalised' && ! $run()->salaries_paid_at)
                ->modalDescription(fn () => 'Records '.Acc::money($run()->total_net).' net pay leaving the bank (Dr Net salaries payable / Cr bank). Upload the bank file to your bank first.')
                ->schema([
                    Select::make('bank_account_id')->label('Paid from')->options(fn () => Account::options(['asset'], true, ['bank']))->required()
                        ->default(fn () => AccountingSetting::current()->default_bank_account_id),
                    DatePicker::make('date')->required()->native(false)->default(fn () => $run()->pay_date->toDateString()),
                ])
                ->action(function (array $data) {
                    Acc::attempt(fn () => $this->svc()->recordSalaryPayment($this->getRecord(), (int) $data['bank_account_id'], $data['date'], Auth::user()), 'Salary payment recorded');
                    $this->refreshRun();
                }),
            Action::make('bankFile')->label('Bank file')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => response()->streamDownload(fn () => print ($this->svc()->bankFile($this->getRecord())), 'salaries-'.$run()->period.'.csv', ['Content-Type' => 'text/csv'])),
            ActionGroup::make([
                Action::make('printAll')->label('Print all payslips')->icon('heroicon-o-printer')
                    ->url(fn () => route('accounting.print.payroll', ['run' => $run()->id]), shouldOpenInNewTab: true),
                Action::make('emailAll')->label('Email payslips')->icon('heroicon-o-envelope')->visible(fn () => $run()->status === 'finalised')
                    ->requiresConfirmation()->modalDescription(fn () => 'Emails each employee their payslip as a PDF'.(AccountingSetting::current()->payslip_password ? ', opened with their ID / passport number' : '').'. People without an email address are skipped.')
                    ->action(function () {
                        $r = app(PayslipMailer::class)->sendRun($this->getRecord());
                        Notification::make()->title($r['sent'].' payslips emailed')->body($r['skipped'] ? $r['skipped'].' skipped (no email address or mail not set up)' : null)
                            ->color($r['skipped'] ? 'warning' : 'success')->send();
                    }),
                Action::make('register')->label('Payroll register (Excel)')->icon('heroicon-o-table-cells')
                    ->action(fn () => response()->streamDownload(fn () => print ($this->svc()->registerCsv($this->getRecord())), 'payroll-register-'.$run()->period.'.csv', ['Content-Type' => 'text/csv'])),
                Action::make('journal')->label('View journal')->icon('heroicon-o-book-open')->visible(fn () => (bool) $run()->journal_entry_id)
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')->modalWidth('4xl')
                    ->modalContent(fn () => $this->journalHtml()),
                Action::make('undoPay')->label('Undo salary payment')->icon('heroicon-o-arrow-uturn-left')->color('warning')
                    ->visible(fn () => (bool) $run()->salaries_paid_at && Acc::can('manage'))->requiresConfirmation()
                    ->action(function () {
                        Acc::attempt(fn () => $this->svc()->undoSalaryPayment($this->getRecord()), 'Salary payment undone');
                        $this->refreshRun();
                    }),
                Action::make('reopen')->label('Reopen run')->icon('heroicon-o-lock-open')->color('warning')
                    ->visible(fn () => $run()->status === 'finalised' && Acc::can('manage'))
                    ->requiresConfirmation()->modalDescription('Voids the payroll posting so the run can be corrected and finalised again. Only before salaries were paid.')
                    ->action(function () {
                        Acc::attempt(fn () => $this->svc()->reopen($this->getRecord()), 'Reopened');
                        $this->refreshRun();
                    }),
                Action::make('delete')->label('Delete draft')->icon('heroicon-o-trash')->color('danger')->visible($draft)
                    ->requiresConfirmation()->modalDescription('Deletes the draft payslips. Once-off inputs stay and are picked up by the next run for this period.')
                    ->action(function () {
                        $this->getRecord()->payslips()->each(fn (Payslip $s) => $s->delete());
                        $this->getRecord()->delete();
                        $this->redirect(PayrollRunResource::getUrl('index'));
                    }),
            ])->label('More')->button()->color('gray'),
        ];
    }

    public function table(Table $table): Table
    {
        $variance = $this->svc()->variance($this->getRecord());

        return $table
            ->query(fn (): Builder => Payslip::query()->with(['employee.department', 'lines'])->where('payroll_run_id', $this->getRecord()->id))
            ->defaultSort(fn (Builder $query) => $query->orderBy(\App\Models\Accounting\Employee::query()->select('name')->whereColumn('acc_employees.id', 'acc_payslips.employee_id')))
            ->columns([
                TextColumn::make('employee.name')->label('Employee')->weight('bold')->searchable()
                    ->description(fn (Payslip $s) => trim(($s->employee?->employee_number ?? '').' · '.($s->employee?->department?->name ?? ''), ' ·').($s->is_final ? ' · FINAL PAY' : '')),
                TextColumn::make('gross')->label('Gross')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()
                    ->description(fn (Payslip $s) => $s->hours_worked !== null ? rtrim(rtrim(number_format($s->hours_worked, 2), '0'), '.').' h' : null),
                TextColumn::make('paye')->label('PAYE')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('uif_employee')->label('UIF')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->toggleable(),
                TextColumn::make('deductions')->label('Deductions')->state(fn (Payslip $s) => $s->retirement + $s->other_deductions)->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('net')->label('Net pay')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->weight('bold')
                    ->color(fn (Payslip $s) => $s->net < 0 ? 'danger' : null)
                    ->description(function (Payslip $s) use ($variance) {
                        $v = $variance[$s->employee_id] ?? null;
                        if (! $v) {
                            return null;
                        }
                        if ($v['new']) {
                            return 'New this period';
                        }

                        return abs($v['net_change']) >= 0.01 ? ($v['net_change'] > 0 ? '▲ ' : '▼ ').Acc::money(abs($v['net_change'])).' vs last' : 'Same as last';
                    }),
                TextColumn::make('eti')->label('ETI')->formatStateUsing(fn ($state) => $state > 0 ? Acc::money($state) : '—')->alignEnd()->toggleable(),
                TextColumn::make('cost')->label('Cost to company')->state(fn (Payslip $s) => $s->gross + $s->uif_employer + $s->sdl + $s->employer_contributions)
                    ->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('warnings')->label('')->state(fn (Payslip $s) => count($s->warnings ?? []) ? '⚠ '.count($s->warnings) : '')
                    ->color('warning')->tooltip(fn (Payslip $s) => implode("\n", $s->warnings ?? [])),
            ])
            ->filters([Filter::make('warnings')->label('Only payslips with warnings')->query(fn (Builder $query) => $query->whereNotNull('warnings')->where('warnings', '!=', '[]'))])
            ->recordActions([
                Action::make('inputs')->label('Inputs')->icon('heroicon-o-pencil-square')->visible(fn () => $this->getRecord()->status === 'draft')
                    ->modalHeading(fn (Payslip $record) => 'Once-off inputs · '.$record->employee?->name)->modalWidth('5xl')
                    ->modalDescription('Overtime hours, bonuses, commission, back pay, hours or days worked (hourly / daily staff) and any other once-off lines for this pay period only.')
                    ->schema([
                        Repeater::make('rows')->hiddenLabel()->addActionLabel('Add input')->defaultItems(0)->schema([Grid::make(12)->schema([
                            Select::make('kind')->options(PayrollInput::KINDS)->default('item')->required()->live()->columnSpan(3),
                            Select::make('pay_item_id')->label('Pay item')->options(fn () => PayItem::options())->searchable()->live()
                                ->visible(fn (Get $get) => ($get('kind') ?? 'item') === 'item')->required(fn (Get $get) => ($get('kind') ?? 'item') === 'item')->columnSpan(4),
                            TextInput::make('quantity')->label(fn (Get $get) => match ($get('kind')) { 'hours' => 'Hours', 'days' => 'Days', default => 'Qty (hours / days)' })->numeric()
                                ->visible(fn (Get $get) => in_array($get('kind'), ['hours', 'days'], true) || in_array(PayItem::query()->whereKey($get('pay_item_id'))->value('calc_type'), ['hours_x_rate', 'days_x_rate'], true))
                                ->columnSpan(2),
                            TextInput::make('amount')->label(fn (Get $get) => $get('kind') === 'tax_override' ? 'Tax (R)' : 'Amount (R)')->numeric()
                                ->visible(fn (Get $get) => $get('kind') === 'tax_override' || (($get('kind') ?? 'item') === 'item' && in_array(PayItem::query()->whereKey($get('pay_item_id'))->value('calc_type'), ['fixed', null], true)))
                                ->columnSpan(2),
                            TextInput::make('notes')->maxLength(255)->columnSpan(12),
                        ])]),
                    ])
                    ->fillForm(fn (Payslip $record) => ['rows' => PayrollInput::query()->where('payroll_run_id', $this->getRecord()->id)->where('employee_id', $record->employee_id)->get()
                        ->map(fn (PayrollInput $i) => ['kind' => $i->kind, 'pay_item_id' => $i->pay_item_id, 'quantity' => $i->quantity, 'amount' => $i->kind === 'tax_override' ? ($i->tax_amount ?? $i->amount) : $i->amount,
                            'tax_amount' => $i->kind === 'tax_override' ? null : $i->tax_amount, 'notes' => $i->notes])->all()])
                    ->action(function (Payslip $record, array $data) {
                        $rows = array_map(fn ($r) => ($r['kind'] ?? 'item') === 'tax_override' ? ['kind' => 'tax_override', 'tax_amount' => $r['amount'] ?? null, 'amount' => null,
                            'quantity' => null, 'notes' => $r['notes'] ?? null] : $r + ['tax_amount' => null], array_values($data['rows'] ?? []));
                        Acc::orHalt(fn () => $this->svc()->saveInputs($this->getRecord(), $record->employee, $rows, Auth::user()), 'Inputs saved — payslip recalculated');
                        $this->refreshRun();
                    }),
                Action::make('payslip')->label('Payslip')->icon('heroicon-o-document-text')->color('gray')
                    ->url(fn (Payslip $s) => route('accounting.print.payslip', ['payslip' => $s->id]), shouldOpenInNewTab: true),
                ActionGroup::make([
                    Action::make('email')->label('Email payslip')->icon('heroicon-o-envelope')->visible(fn () => $this->getRecord()->status === 'finalised')
                        ->action(function (Payslip $record) {
                            $ok = app(PayslipMailer::class)->send($record);
                            Notification::make()->title($ok ? 'Payslip emailed' : 'Not sent — no email address on file, or mail is not set up')->color($ok ? 'success' : 'warning')->send();
                        }),
                    Action::make('employee')->label('Open employee')->icon('heroicon-o-user')->url(fn (Payslip $s) => EmployeeResource::getUrl('edit', ['record' => $s->employee_id])),
                    Action::make('recalc')->label('Recalculate this payslip')->icon('heroicon-o-arrow-path')->visible(fn () => $this->getRecord()->status === 'draft')
                        ->action(function (Payslip $record) {
                            Acc::attempt(fn () => $this->svc()->recalculateEmployee($this->getRecord(), $record->employee), 'Recalculated');
                            $this->refreshRun();
                        }),
                ]),
            ])
            ->paginated([25, 50, 100]);
    }

    protected function journalHtml(): HtmlString
    {
        $je = $this->getRecord()->journal()->with('lines.account', 'lines.costCentre')->first();
        if (! $je) {
            return new HtmlString('');
        }
        $td = 'padding:6px 8px;border-bottom:1px solid rgba(127,127,127,.15);font-size:13px';
        $r = $td.';text-align:right;font-variant-numeric:tabular-nums';
        $h = '<div style="margin-bottom:8px;font-size:13px">'.e($je->number).' · '.e($je->date->format('j M Y')).'</div><table style="width:100%;border-collapse:collapse"><thead><tr><th style="'.$td.';text-align:left">Account</th><th style="'.$td.';text-align:left">Cost centre</th><th style="'.$r.'">Debit</th><th style="'.$r.'">Credit</th></tr></thead><tbody>';
        foreach ($je->lines as $l) {
            $h .= '<tr><td style="'.$td.'">'.e($l->account?->code.' '.$l->account?->name).'<div style="color:#6b7280;font-size:12px">'.e($l->description).'</div></td><td style="'.$td.'">'.e($l->costCentre?->name ?? '—').'</td><td style="'.$r.'">'.($l->debit > 0 ? e(Acc::money($l->debit)) : '').'</td><td style="'.$r.'">'.($l->credit > 0 ? e(Acc::money($l->credit)) : '').'</td></tr>';
        }

        return new HtmlString($h.'<tr><td style="'.$td.';font-weight:700" colspan="2">Total</td><td style="'.$r.';font-weight:700">'.e(Acc::money($je->lines->sum('debit'))).'</td><td style="'.$r.';font-weight:700">'.e(Acc::money($je->lines->sum('credit'))).'</td></tr></tbody></table>');
    }

    protected function getViewData(): array
    {
        $run = $this->getRecord();
        $slips = $run->payslips()->with('employee')->get();
        $warnings = $slips->filter(fn ($s) => ! empty($s->warnings))->map(fn ($s) => ['name' => $s->employee?->name, 'items' => $s->warnings])->values();

        return [
            'run' => $run, 'count' => $slips->count(), 'warnings' => $warnings,
            'employerCost' => round($slips->sum('gross') + $slips->sum('uif_employer') + $slips->sum('sdl') + $slips->sum('employer_contributions'), 2),
            'uifEmployee' => round($slips->sum('uif_employee'), 2),
        ];
    }
}
