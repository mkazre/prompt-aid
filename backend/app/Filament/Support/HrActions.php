<?php

namespace App\Filament\Support;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Models\Hr\ChangeRequest;
use App\Models\Hr\ExpenseClaim;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\LeaveType;
use App\Models\Hr\Timesheet;
use App\Services\Hr\EssAccess;
use App\Services\Hr\ExpenseClaimService;
use App\Services\Hr\LeaveService;
use App\Services\Hr\PublicHolidays;
use App\Services\Hr\TimesheetService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/**
 * Columns, forms and actions for leave, timesheets, expense claims and bank-detail changes, shared by self-service
 * (My workspace), the approvals inbox and the HR screens so the rules are the same everywhere.
 */
class HrActions
{
    public static function fileUrl(string $kind, int $id): string
    {
        return route('ess.file', ['kind' => $kind, 'id' => $id]);
    }

    // ---------------------------------------------------------------- Leave

    /** @param  bool  $hr  show the employee picker and "approve now" */
    public static function leaveForm(?int $employeeId = null, bool $hr = false): array
    {
        $emp = fn (Get $get) => Employee::query()->find($employeeId ?? $get('employee_id'));

        return [
            Grid::make(2)->schema([
                Select::make('employee_id')->label('Employee')->visible($hr && ! $employeeId)->required($hr && ! $employeeId)->searchable()->live()
                    ->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('leave_type_id')->label('Type of leave')->options(fn () => LeaveType::options())->required()->live()
                    ->default(fn () => LeaveType::byCode('ANNUAL')?->id)
                    ->helperText(function (Get $get) use ($emp) {
                        $e = $emp($get);
                        $t = LeaveType::query()->find($get('leave_type_id'));
                        if (! $e || ! $t) {
                            return null;
                        }
                        if (! $t->tracksBalance()) {
                            return $t->is_paid ? null : 'Unpaid — deducted from pay.';
                        }
                        $b = app(LeaveService::class)->balance($e, $t);

                        return LeaveService::fmt($b['available']).' days available'.($b['pending'] > 0 ? ' ('.LeaveService::fmt($b['pending']).' awaiting approval)' : '').'.';
                    }),
                DatePicker::make('start_date')->label('First day')->required()->native(false)->live()->default(now()->toDateString()),
                DatePicker::make('end_date')->label('Last day')->required()->native(false)->live()->default(now()->toDateString())
                    ->afterOrEqual('start_date')
                    ->helperText(function (Get $get) use ($emp) {
                        $e = $emp($get);
                        if (! $e || ! $get('start_date') || ! $get('end_date') || $get('end_date') < $get('start_date')) {
                            return null;
                        }
                        $days = app(LeaveService::class)->daysFor($e, $get('start_date'), $get('end_date'), (bool) $get('half_day'));
                        $hol = PublicHolidays::between($get('start_date'), $get('end_date'));

                        return LeaveService::fmt($days).' working '.($days == 1 ? 'day' : 'days').($hol ? ' (excludes '.implode(', ', $hol).')' : '');
                    }),
                Toggle::make('half_day')->label('Half day')->inline(false)->live()
                    ->visible(fn (Get $get) => $get('start_date') && $get('start_date') === $get('end_date')),
                Textarea::make('reason')->label('Reason / note')->rows(2)->maxLength(1000)->columnSpanFull(),
                FileUpload::make('attachment_path')->label('Attachment (e.g. medical certificate)')->disk('local')->directory('hr-leave')->visibility('private')
                    ->storeFileNamesIn('attachment_name')->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/heic'])->maxSize(8192)
                    ->helperText(function (Get $get) {
                        $t = LeaveType::query()->find($get('leave_type_id'));

                        return $t?->note_required_after_days ? 'A medical certificate is needed for more than '.$t->note_required_after_days.' days in a row.' : null;
                    })->columnSpanFull(),
                Toggle::make('approve_now')->label('Approve now (captured by HR)')->visible($hr)->default(true)->inline(false),
            ]),
        ];
    }

    public static function leaveColumns(bool $showEmployee = true): array
    {
        return array_values(array_filter([
            $showEmployee ? TextColumn::make('employee.name')->label('Employee')->searchable()->sortable()->weight('bold')
                ->description(fn (LeaveRequest $r) => $r->employee?->department?->name) : null,
            TextColumn::make('type.name')->label('Leave')->badge()->color(fn (LeaveRequest $r) => $r->type?->is_paid ? 'info' : 'gray'),
            TextColumn::make('start_date')->label('Dates')->formatStateUsing(fn ($state, LeaveRequest $r) => $r->period())->sortable(),
            TextColumn::make('days')->formatStateUsing(fn ($state) => LeaveService::fmt((float) $state))->alignEnd(),
            TextColumn::make('reason')->limit(40)->tooltip(fn (LeaveRequest $r) => $r->reason)->toggleable()
                ->description(fn (LeaveRequest $r) => $r->attachment_path ? '📎 '.($r->attachment_name ?: 'attachment') : null),
            TextColumn::make('status')->formatStateUsing(fn ($state) => LeaveRequest::STATUSES[$state] ?? $state)->badge()
                ->color(fn ($state) => LeaveRequest::COLORS[$state] ?? 'gray')
                ->description(fn (LeaveRequest $r) => $r->decided_at && $r->status !== 'pending' ? $r->decider?->name.' · '.$r->decided_at->format('j M').($r->decision_note ? ' — '.$r->decision_note : '') : null),
        ]));
    }

    /** approve / decline / cancel / attachment; $self = the employee's own list (cancel own only). */
    public static function leaveActions(bool $self = false, bool $hr = false): array
    {
        return [
            Action::make('approve')->label('Approve')->icon('heroicon-o-check')->color('success')
                ->visible(fn (LeaveRequest $record) => ! $self && $record->status === 'pending' && EssAccess::canApprove($record->employee))
                ->modalHeading(fn (LeaveRequest $record) => 'Approve '.$record->type?->name.' for '.$record->employee?->name)
                ->modalDescription(fn (LeaveRequest $record) => self::leaveSummary($record))
                ->schema([TextInput::make('note')->label('Note to the employee (optional)')->maxLength(255)])
                ->action(fn (LeaveRequest $record, array $data) => Acc::orHalt(fn () => app(LeaveService::class)->approve($record, Auth::user(), $data['note'] ?? null), 'Leave approved')),
            Action::make('decline')->label('Decline')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn (LeaveRequest $record) => ! $self && $record->status === 'pending' && EssAccess::canApprove($record->employee))
                ->schema([Textarea::make('note')->label('Reason (shown to the employee)')->required()->maxLength(500)])
                ->action(fn (LeaveRequest $record, array $data) => Acc::orHalt(fn () => app(LeaveService::class)->decline($record, Auth::user(), $data['note']), 'Leave declined')),
            Action::make('cancel')->label($self ? 'Cancel' : 'Cancel leave')->icon('heroicon-o-arrow-uturn-left')->color('gray')->requiresConfirmation()
                ->visible(fn (LeaveRequest $record) => $self
                    ? ($record->status === 'pending' || ($record->status === 'approved' && $record->start_date->gt(now()->startOfDay())))
                    : ($hr && in_array($record->status, ['pending', 'approved'], true)))
                ->modalDescription(fn (LeaveRequest $record) => $record->status === 'approved' ? 'The days go back to the balance; any pay deduction for unpaid leave is reversed if that payroll is still open.' : null)
                ->action(fn (LeaveRequest $record) => Acc::orHalt(fn () => app(LeaveService::class)->cancel($record, Auth::user(), asHr: ! $self), 'Leave cancelled')),
            Action::make('attachment')->label('Attachment')->icon('heroicon-o-paper-clip')->color('gray')
                ->visible(fn (LeaveRequest $record) => (bool) $record->attachment_path)
                ->url(fn (LeaveRequest $record) => self::fileUrl('leave', $record->id), shouldOpenInNewTab: true),
        ];
    }

    private static function leaveSummary(LeaveRequest $r): HtmlString
    {
        $t = $r->type;
        $line = e($r->period()).' · '.LeaveService::fmt($r->days).' '.($r->days == 1 ? 'day' : 'days');
        if ($t?->tracksBalance()) {
            $b = app(LeaveService::class)->balance($r->employee, $t, null, $r->id);
            $line .= ' · balance before this: '.LeaveService::fmt($b['available']).' days';
        } elseif ($t && ! $t->is_paid) {
            $line .= ' · unpaid (deducted from pay)';
        }
        if ($r->reason) {
            $line .= '<br><i>'.e($r->reason).'</i>';
        }
        if ($t?->note_required_after_days && $r->days > $t->note_required_after_days && ! $r->attachment_path) {
            $line .= '<br><b style="color:#B7791F">No medical certificate attached.</b>';
        }

        return new HtmlString($line);
    }

    // ---------------------------------------------------------------- Timesheets

    public static function timesheetColumns(bool $showEmployee = true): array
    {
        $h = fn ($state) => (float) $state > 0 ? LeaveService::fmt((float) $state) : '—';

        return array_values(array_filter([
            $showEmployee ? TextColumn::make('employee.name')->label('Employee')->searchable()->sortable()->weight('bold') : null,
            TextColumn::make('week_start')->label('Week')->formatStateUsing(fn ($state, Timesheet $r) => $r->week_start->format('j M').' – '.$r->week_start->copy()->addDays(6)->format('j M Y'))->sortable(),
            TextColumn::make('normal_hours')->label('Normal')->formatStateUsing($h)->alignEnd(),
            TextColumn::make('ot15_hours')->label('OT 1.5×')->formatStateUsing($h)->alignEnd(),
            TextColumn::make('ot20_hours')->label('Sunday / 2×')->formatStateUsing($h)->alignEnd(),
            TextColumn::make('ph_hours')->label('Public hol.')->formatStateUsing($h)->alignEnd(),
            TextColumn::make('status')->formatStateUsing(fn ($state) => Timesheet::STATUSES[$state] ?? $state)->badge()->color(fn ($state) => Timesheet::COLORS[$state] ?? 'gray')
                ->description(fn (Timesheet $r) => $r->decision_note && $r->status === 'rejected' ? $r->decision_note : null),
        ]));
    }

    public static function timesheetDetail(Timesheet $t): HtmlString
    {
        $t->loadMissing('entries');
        $cell = 'padding:6px 8px;border-bottom:1px solid rgba(127,127,127,.15)';
        $rows = '';
        foreach ($t->entries as $en) {
            $n = fn ($v) => $v > 0 ? LeaveService::fmt($v) : '·';
            $rows .= '<tr><td style="'.$cell.'">'.$en->date->format('D j M').'</td><td style="'.$cell.';text-align:right">'.$n($en->normal_hours).'</td><td style="'.$cell.';text-align:right">'.$n($en->ot15_hours)
                .'</td><td style="'.$cell.';text-align:right">'.$n($en->ot20_hours).'</td><td style="'.$cell.';text-align:right">'.$n($en->ph_hours).'</td><td style="'.$cell.';color:#6b7280">'.e((string) $en->note).'</td></tr>';
        }
        $head = '<tr style="font-size:11px;text-transform:uppercase;color:#6b7280"><th style="text-align:left;'.$cell.'">Day</th><th style="text-align:right;'.$cell.'">Normal</th><th style="text-align:right;'.$cell.'">OT 1.5×</th><th style="text-align:right;'.$cell.'">Sun / 2×</th><th style="text-align:right;'.$cell.'">Public hol.</th><th style="'.$cell.'"></th></tr>';
        $foot = '<tr style="font-weight:700"><td style="'.$cell.'">Total</td><td style="'.$cell.';text-align:right">'.LeaveService::fmt($t->normal_hours).'</td><td style="'.$cell.';text-align:right">'.LeaveService::fmt($t->ot15_hours)
            .'</td><td style="'.$cell.';text-align:right">'.LeaveService::fmt($t->ot20_hours).'</td><td style="'.$cell.';text-align:right">'.LeaveService::fmt($t->ph_hours).'</td><td></td></tr>';

        return new HtmlString('<table style="width:100%;border-collapse:collapse;font-size:13px">'.$head.$rows.$foot.'</table>'.($t->note ? '<p style="margin-top:8px;font-size:13px"><i>'.e($t->note).'</i></p>' : ''));
    }

    public static function timesheetActions(bool $hr = false): array
    {
        return [
            Action::make('view')->label('View')->icon('heroicon-o-eye')->color('gray')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalHeading(fn (Timesheet $record) => $record->employee?->name.' · '.$record->label())
                ->modalContent(fn (Timesheet $record) => self::timesheetDetail($record)),
            Action::make('approve')->label('Approve')->icon('heroicon-o-check')->color('success')
                ->visible(fn (Timesheet $record) => $record->status === 'submitted' && EssAccess::canApprove($record->employee))
                ->modalHeading(fn (Timesheet $record) => 'Approve '.$record->employee?->name.' · '.$record->label())
                ->modalDescription('Overtime and public-holiday hours (and hours / days worked for hourly or daily staff) go into the payroll.')
                ->modalContent(fn (Timesheet $record) => self::timesheetDetail($record))
                ->schema([TextInput::make('note')->label('Note (optional)')->maxLength(255)])
                ->action(fn (Timesheet $record, array $data) => Acc::orHalt(fn () => app(TimesheetService::class)->approve($record, Auth::user(), $data['note'] ?? null), 'Timesheet approved')),
            Action::make('reject')->label('Send back')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                ->visible(fn (Timesheet $record) => $record->status === 'submitted' && EssAccess::canApprove($record->employee))
                ->schema([Textarea::make('note')->label('What needs fixing?')->required()->maxLength(500)])
                ->action(fn (Timesheet $record, array $data) => Acc::orHalt(fn () => app(TimesheetService::class)->reject($record, Auth::user(), $data['note']), 'Timesheet sent back')),
            Action::make('reopen')->label('Reopen')->icon('heroicon-o-lock-open')->color('gray')->requiresConfirmation()
                ->visible(fn (Timesheet $record) => $hr && $record->status === 'approved')
                ->modalDescription('Back to draft so it can be corrected. Its hours are taken out of the payroll (not possible once that payroll is finalised).')
                ->action(fn (Timesheet $record) => Acc::orHalt(fn () => app(TimesheetService::class)->reopen($record), 'Timesheet reopened')),
        ];
    }

    // ---------------------------------------------------------------- Expense claims

    public static function claimColumns(bool $showEmployee = true): array
    {
        return array_values(array_filter([
            TextColumn::make('reference')->label('Claim')->weight('bold')->searchable()->description(fn (ExpenseClaim $r) => $r->title),
            $showEmployee ? TextColumn::make('employee.name')->label('Employee')->searchable()->sortable() : null,
            TextColumn::make('submitted_at')->label('Submitted')->date('j M Y')->sortable()->placeholder('—'),
            TextColumn::make('total')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->weight('bold')
                ->description(fn (ExpenseClaim $r) => $r->vat_total > 0 ? 'VAT '.Acc::money($r->vat_total) : null),
            TextColumn::make('payout')->label('Paid')->formatStateUsing(fn ($state) => $state === 'bank' ? 'By bank' : 'With payroll')->color('gray'),
            TextColumn::make('status')->formatStateUsing(fn ($state) => ExpenseClaim::STATUSES[$state] ?? $state)->badge()->color(fn ($state) => ExpenseClaim::COLORS[$state] ?? 'gray')
                ->description(fn (ExpenseClaim $r) => $r->status === 'declined' && $r->decision_note ? $r->decision_note
                    : ($r->status === 'approved' && $r->payout === 'payroll' ? ($r->payrollInput?->run ? 'In payroll '.$r->payrollInput->run->label() : 'Next payroll') : null)),
        ]));
    }

    public static function claimDetail(ExpenseClaim $c): HtmlString
    {
        $c->loadMissing(['lines.account']);
        $cell = 'padding:6px 8px;border-bottom:1px solid rgba(127,127,127,.15);vertical-align:top';
        $rows = '';
        $transport = false;
        foreach ($c->lines as $l) {
            $check = \App\Services\Field\TransportService::lineCheck($l);
            $transport = $transport || $check !== null;
            $verify = $check === null ? '' : '<br><span style="font-size:12px;font-weight:600;color:'.($check['ok'] ? '#047857' : '#b45309').'">'
                .($check['ok'] ? '✓ ' : '⚠ ').e($check['text']).'</span>';
            $slip = $l->receipt_path ? '<a href="'.e(self::fileUrl('receipt', $l->id)).'" target="_blank" style="color:#D0211C;font-weight:600">slip</a>' : ($l->category === 'mileage' ? '' : '<span style="color:#B7791F">no slip</span>');
            $rows .= '<tr><td style="'.$cell.'">'.$l->date->format('j M').'</td><td style="'.$cell.'"><b>'.e($l->description).'</b><br><span style="color:#6b7280;font-size:12px">'
                .e(ExpenseClaim::CATEGORIES[$l->category][0] ?? $l->category).($l->distance_km ? ' · '.LeaveService::fmt($l->distance_km).' km' : '').($l->account ? ' · '.e($l->account->code.' '.$l->account->name) : '')
                .'</span>'.$verify.'</td><td style="'.$cell.';text-align:right">'.Acc::money($l->amount).($l->vat_amount > 0 ? '<br><span style="color:#6b7280;font-size:12px">VAT '.Acc::money($l->vat_amount).'</span>' : '')
                .'</td><td style="'.$cell.';text-align:right">'.$slip.'</td></tr>';
        }

        $budget = '';
        if ($transport && ($b = \App\Services\Field\TransportService::budgetFor($c->lines->first()?->date ? \Illuminate\Support\Carbon::parse($c->lines->first()->date) : null)) && $b['budget'] > 0) {
            $over = $b['left'] < 0;
            $budget = '<div style="margin-bottom:10px;padding:8px 12px;border-radius:10px;font-size:13px;background:'.($over ? 'rgba(208,33,28,.08)' : 'rgba(37,125,224,.07)').'">'
                .'<b>Field transport budget:</b> '.Acc::money($b['used']).' paid or approved, '.Acc::money($b['pending']).' waiting for approval, of '.Acc::money($b['budget'])
                .' · '.($over ? '<b style="color:#b91c1c">'.Acc::money(-$b['left']).' over budget</b>' : Acc::money($b['left']).' left').'</div>';
        }

        return new HtmlString($budget.'<table style="width:100%;border-collapse:collapse;font-size:13px">'.$rows.'<tr style="font-weight:800"><td style="'.$cell.'"></td><td style="'.$cell.'">Total</td><td style="'.$cell.';text-align:right">'
            .Acc::money($c->total).'</td><td></td></tr></table>');
    }

    public static function claimActions(bool $hr = false): array
    {
        return [
            Action::make('view')->label('View')->icon('heroicon-o-eye')->color('gray')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalHeading(fn (ExpenseClaim $record) => $record->reference.' · '.$record->title)
                ->modalContent(fn (ExpenseClaim $record) => self::claimDetail($record)),
            Action::make('approve')->label('Approve')->icon('heroicon-o-check')->color('success')->modalWidth('3xl')
                ->visible(fn (ExpenseClaim $record) => $record->status === 'submitted' && EssAccess::canApprove($record->employee))
                ->modalHeading(fn (ExpenseClaim $record) => 'Approve '.$record->reference.' · '.$record->employee?->name.' · '.Acc::money($record->total))
                ->modalContent(fn (ExpenseClaim $record) => self::claimDetail($record))
                ->fillForm(fn (ExpenseClaim $record) => ['payout' => $record->payout ?: 'payroll']
                    + $record->lines->mapWithKeys(fn ($l) => ['account_'.$l->id => $l->account_id ?: app(ExpenseClaimService::class)->defaultAccount($l->category)])->all())
                ->schema(fn (ExpenseClaim $record) => [
                    Select::make('payout')->label('Pay it')->options(ExpenseClaim::PAYOUTS)->required(),
                    Grid::make(2)->schema($record->lines->map(fn ($l) => Select::make('account_'.$l->id)->label($l->description.' · '.Acc::money($l->amount))
                        ->options(fn () => Account::options(['expense', 'asset']))->searchable()->required())->all())->visible(EssAccess::isHr()),
                    TextInput::make('note')->label('Note (optional)')->maxLength(255),
                ])
                ->action(function (ExpenseClaim $record, array $data) {
                    $accounts = [];
                    foreach ($record->lines as $l) {
                        if (! empty($data['account_'.$l->id])) {
                            $accounts[$l->id] = (int) $data['account_'.$l->id];
                        }
                    }
                    Acc::orHalt(fn () => app(ExpenseClaimService::class)->approve($record, Auth::user(), $data['payout'] ?? 'payroll', $accounts, $data['note'] ?? null), 'Claim approved');
                }),
            Action::make('decline')->label('Decline')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn (ExpenseClaim $record) => $record->status === 'submitted' && EssAccess::canApprove($record->employee))
                ->schema([Textarea::make('note')->label('Reason (shown to the employee)')->required()->maxLength(500)])
                ->action(fn (ExpenseClaim $record, array $data) => Acc::orHalt(fn () => app(ExpenseClaimService::class)->decline($record, Auth::user(), $data['note']), 'Claim declined')),
            Action::make('payBank')->label('Pay by bank')->icon('heroicon-o-banknotes')->color('info')
                ->visible(fn (ExpenseClaim $record) => $hr && $record->status === 'approved' && Acc::can('post'))
                ->modalDescription(fn (ExpenseClaim $record) => 'Records the transfer of '.Acc::money($record->total).' to '.$record->employee?->name.'.'
                    .($record->payout === 'payroll' ? ' It is taken out of the payroll.' : ''))
                ->schema([
                    Select::make('bank_account_id')->label('Paid from')->options(fn () => Account::options(['asset'], true, ['bank']))->required()
                        ->default(fn () => AccountingSetting::current()->default_bank_account_id),
                    DatePicker::make('date')->required()->native(false)->default(now()->toDateString()),
                ])
                ->action(fn (ExpenseClaim $record, array $data) => Acc::orHalt(fn () => app(ExpenseClaimService::class)->payByBank($record, (int) $data['bank_account_id'], $data['date'], Auth::user()), 'Payment recorded')),
            Action::make('unapprove')->label('Undo approval')->icon('heroicon-o-arrow-uturn-left')->color('gray')->requiresConfirmation()
                ->visible(fn (ExpenseClaim $record) => $hr && $record->status === 'approved')
                ->modalDescription('Voids the expense journal and takes the claim out of the payroll; it goes back to "awaiting approval".')
                ->action(fn (ExpenseClaim $record) => Acc::orHalt(fn () => app(ExpenseClaimService::class)->unapprove($record), 'Approval undone')),
        ];
    }

    // ---------------------------------------------------------------- Bank detail changes

    public static function changeColumns(): array
    {
        return [
            TextColumn::make('employee.name')->label('Employee')->weight('bold')->searchable(),
            TextColumn::make('changes')->label('New account')->state(fn (ChangeRequest $r) => ($r->changes['bank_name'] ?? '').' · ···'.substr((string) ($r->changes['bank_account_number'] ?? ''), -4)),
            TextColumn::make('created_at')->label('Requested')->dateTime('j M Y H:i'),
            TextColumn::make('status')->formatStateUsing(fn ($state) => ChangeRequest::STATUSES[$state] ?? $state)->badge()
                ->color(fn ($state) => ['pending' => 'warning', 'approved' => 'success', 'declined' => 'danger'][$state] ?? 'gray'),
        ];
    }

    public static function changeActions(): array
    {
        $detail = function (ChangeRequest $r) {
            $c = $r->changes;
            $e = $r->employee;
            $row = fn ($k, $old, $new) => '<tr><td style="padding:5px 8px;color:#6b7280">'.$k.'</td><td style="padding:5px 8px">'.e((string) $old).'</td><td style="padding:5px 8px;font-weight:700">'.e((string) $new).'</td></tr>';

            return new HtmlString('<table style="width:100%;font-size:13px"><tr style="font-size:11px;color:#6b7280;text-transform:uppercase"><td></td><td style="padding:5px 8px">Now</td><td style="padding:5px 8px">Requested</td></tr>'
                .$row('Bank', $e->bank_name, $c['bank_name'] ?? '').$row('Branch code', $e->bank_branch_code, $c['bank_branch_code'] ?? '')
                .$row('Account number', $e->bank_account_number, $c['bank_account_number'] ?? '').$row('Account type', $e->bank_account_type, $c['bank_account_type'] ?? '')
                .$row('Account holder', $e->bank_account_holder, $c['bank_account_holder'] ?? '').'</table>'
                .'<p style="margin-top:10px;font-size:13px"><a href="'.e(self::fileUrl('change', $r->id)).'" target="_blank" style="color:#D0211C;font-weight:700">Open the bank confirmation letter</a> — check the name and number match before approving. If in doubt, phone the employee on the number you already have.</p>');
        };

        return [
            Action::make('approve')->label('Review')->icon('heroicon-o-shield-check')->color('warning')
                ->visible(fn (ChangeRequest $record) => $record->status === 'pending' && EssAccess::isHr())
                ->modalHeading(fn (ChangeRequest $record) => 'Bank details change · '.$record->employee?->name)
                ->modalContent($detail)
                ->schema([TextInput::make('note')->label('Note (shown to the employee if declined)')->maxLength(255)])
                ->modalSubmitActionLabel('Approve change')
                ->extraModalFooterActions(fn (Action $action) => [
                    $action->makeModalSubmitAction('decline', arguments: ['decline' => true])->label('Decline')->color('danger'),
                ])
                ->action(fn (ChangeRequest $record, array $data, array $arguments) => Acc::orHalt(fn () => EssAccess::decideChange($record, ! ($arguments['decline'] ?? false), Auth::user(), $data['note'] ?? null),
                    ($arguments['decline'] ?? false) ? 'Change declined' : 'Bank details updated')),
        ];
    }
}
