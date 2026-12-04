<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\PayItem;
use App\Models\Accounting\PayrollInput;
use App\Models\Accounting\PayrollRun;
use App\Models\Accounting\PayrollTaxTable;
use App\Models\Accounting\Payslip;
use App\Models\Hr\Loan;
use App\Models\User;
use App\Services\Payroll\PayslipCalculator;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payroll runs for weekly, fortnightly and monthly staff.
 *
 * Finalising posts (per cost centre):
 *   Dr earnings & allowances (Salaries & Wages, or the pay item's account)    Cr PAYE / UIF / SDL payable
 *   Dr employer UIF & SDL, company pension / medical contributions             Cr fund / medical / other deductions payable
 *                                                                              Cr Staff loans (recoveries)
 *                                                                              Cr Net salaries payable
 * Paying salaries (bank file) and SARS (EMP201, less ETI) clear those liabilities.
 */
class PayrollService
{
    public function __construct(private Ledger $ledger, private PayslipCalculator $calc) {}

    /**
     * Resolve a pay period. Monthly: "YYYY-MM". Weekly / fortnightly: the first day (Y-m-d) of the period.
     *
     * @return array{key:string, start:Carbon, end:Carbon}
     */
    public static function period(string $frequency, string $value): array
    {
        if ($frequency === 'monthly') {
            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
                throw ValidationException::withMessages(['period' => 'Use the format YYYY-MM.']);
            }
            $s = Carbon::parse($value.'-01')->startOfDay();

            return ['key' => $value, 'start' => $s, 'end' => $s->copy()->endOfMonth()->startOfDay()];
        }
        if (! in_array($frequency, ['weekly', 'fortnightly'], true)) {
            throw ValidationException::withMessages(['frequency' => 'Unknown pay frequency.']);
        }
        try {
            $s = Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['period' => 'Choose the first day of the pay period.']);
        }

        return ['key' => ($frequency === 'weekly' ? 'W' : 'F').$s->toDateString(), 'start' => $s,
            'end' => $s->copy()->addDays($frequency === 'weekly' ? 6 : 13)];
    }

    /** Suggested next period start for a weekly / fortnightly payroll (the day after the last run ended). */
    public static function nextStart(string $frequency): string
    {
        $last = PayrollRun::query()->where('frequency', $frequency)->orderByDesc('period_end')->value('period_end');

        return $last ? Carbon::parse($last)->addDay()->toDateString() : now()->startOfWeek()->toDateString();
    }

    /** Calculate (or recalculate) a draft run. $period is "YYYY-MM" for monthly runs, or the period's first day otherwise. */
    public function calculate(string $period, string $payDate, string $frequency = 'monthly'): PayrollRun
    {
        $p = self::period($frequency, $period);
        $pay = Carbon::parse($payDate)->startOfDay();
        $table = PayrollTaxTable::forDate($pay->toDateString());
        if (! $table) {
            throw ValidationException::withMessages(['pay_date' => 'No SARS tax table covers '.$pay->format('j M Y')
                .'. Add the tax year under Payroll setup → SARS tax tables (copy last year and update it from the Budget tables).']);
        }
        $run = PayrollRun::query()->firstOrNew(['frequency' => $frequency, 'period' => $p['key']]);
        if ($run->status === 'finalised') {
            throw ValidationException::withMessages(['period' => 'This pay period is already finalised. Reopen it to make changes.']);
        }
        $overlap = PayrollRun::query()->where('frequency', $frequency)->when($run->exists, fn ($query) => $query->whereKeyNot($run->id))
            ->whereDate('period_start', '<=', $p['end']->toDateString())->whereDate('period_end', '>=', $p['start']->toDateString())->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['period' => 'This period overlaps another '.$frequency.' payroll run.']);
        }
        $employees = Employee::query()->with(['department'])->where('is_active', true)->where('pay_frequency', $frequency)
            ->where(fn ($query) => $query->whereNull('start_date')->orWhereDate('start_date', '<=', $p['end']->toDateString()))
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $p['start']->toDateString()))
            ->orderBy('name')->get();
        if ($employees->isEmpty()) {
            throw ValidationException::withMessages(['period' => 'No active '.$frequency.' employees for this period. Add them under Payroll & HR → Employees.']);
        }
        $settings = AccountingSetting::current();
        $sdlLiable = $this->sdlLiable($table, $settings);

        return DB::transaction(function () use ($run, $p, $pay, $table, $employees, $settings, $sdlLiable, $frequency) {
            $run->fill(['pay_date' => $pay->toDateString(), 'tax_table_id' => $table->id, 'tax_year' => $table->label, 'status' => 'draft',
                'period_start' => $p['start']->toDateString(), 'period_end' => $p['end']->toDateString()])->save();
            $run->payslips()->each(fn (Payslip $s) => $s->delete());

            // Pending once-off inputs (no run yet, dated on/before the period end) join this run.
            PayrollInput::query()->whereNull('payroll_run_id')->whereIn('employee_id', $employees->pluck('id'))
                ->whereDate('effective_date', '<=', $p['end']->toDateString())->update(['payroll_run_id' => $run->id]);
            $inputs = PayrollInput::query()->where('payroll_run_id', $run->id)->get()->groupBy('employee_id');

            foreach ($employees as $e) {
                $r = $this->calc->calculate($e, $frequency, $p['start'], $p['end'], $pay, $table, $inputs->get($e->id, collect()), $sdlLiable, $settings, $run->id);
                $slip = $run->payslips()->create($r['slip'] + ['ytd' => null]);
                $slip->lines()->createMany($r['lines']);
                $slip->update(['ytd' => $this->ytd($slip, $run)]);
            }
            $this->totals($run);

            return $run->fresh(['payslips.employee', 'taxTable']);
        });
    }

    /** Recalculate one employee's payslip in a draft run (after their inputs changed). */
    public function recalculateEmployee(PayrollRun $run, Employee $e): void
    {
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft run can change.']);
        }
        $table = $run->taxTable ?? PayrollTaxTable::forDate($run->pay_date->toDateString());
        $settings = AccountingSetting::current();
        DB::transaction(function () use ($run, $e, $table, $settings) {
            $run->payslips()->where('employee_id', $e->id)->get()->each->delete();
            $inputs = PayrollInput::query()->where('payroll_run_id', $run->id)->where('employee_id', $e->id)->get();
            $r = $this->calc->calculate($e, $run->frequency, $run->period_start, $run->period_end, $run->pay_date, $table, $inputs,
                $this->sdlLiable($table, $settings), $settings, $run->id);
            $slip = $run->payslips()->create($r['slip']);
            $slip->lines()->createMany($r['lines']);
            $slip->update(['ytd' => $this->ytd($slip, $run)]);
            $this->totals($run);
        });
    }

    /** Replace one employee's once-off inputs on a draft run, then recalculate their payslip. */
    public function saveInputs(PayrollRun $run, Employee $e, array $rows, ?User $by): void
    {
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft run can change.']);
        }
        DB::transaction(function () use ($run, $e, $rows, $by) {
            PayrollInput::query()->where('payroll_run_id', $run->id)->where('employee_id', $e->id)->delete();
            foreach ($rows as $row) {
                $row += ['quantity' => null, 'amount' => null, 'tax_amount' => null, 'notes' => null, 'pay_item_id' => null];
                $kind = $row['kind'] ?? 'item';
                if ($kind === 'item' && empty($row['pay_item_id'])) {
                    continue;
                }
                PayrollInput::query()->create([
                    'employee_id' => $e->id, 'payroll_run_id' => $run->id, 'kind' => $kind,
                    'pay_item_id' => $kind === 'item' ? (int) $row['pay_item_id'] : null, 'effective_date' => $run->period_end->toDateString(),
                    'quantity' => $row['quantity'] !== null && $row['quantity'] !== '' ? (float) $row['quantity'] : null,
                    'amount' => $row['amount'] !== null && $row['amount'] !== '' ? (float) $row['amount'] : null,
                    'tax_amount' => ($row['tax_amount'] ?? null) !== null && ($row['tax_amount'] ?? '') !== '' ? (float) $row['tax_amount'] : null,
                    'notes' => $row['notes'] ?? null, 'created_by' => $by?->id,
                ]);
            }
            $this->recalculateEmployee($run, $e->fresh());
        });
    }

    public function sdlLiable(PayrollTaxTable $t, AccountingSetting $s): bool
    {
        if (! $s->sdl_registered) {
            return false;
        }
        $annual = Employee::query()->where('is_active', true)->get()->sum(fn (Employee $e) => $e->annualBasic());

        return $annual > $t->sdl_annual_threshold;
    }

    private function totals(PayrollRun $run): void
    {
        $s = $run->payslips()->get();
        $run->update([
            'total_gross' => round($s->sum('gross'), 2), 'total_paye' => round($s->sum('paye'), 2),
            'total_uif' => round($s->sum('uif_employee') + $s->sum('uif_employer'), 2), 'total_sdl' => round($s->sum('sdl'), 2),
            'total_net' => round($s->sum('net'), 2), 'total_employer' => round($s->sum('employer_contributions'), 2),
            'total_eti' => round($s->sum('eti'), 2), 'total_deductions' => round($s->sum('retirement') + $s->sum('other_deductions'), 2),
        ]);
    }

    /** Year-to-date totals (finalised runs in the same tax year, plus this payslip). */
    private function ytd(Payslip $slip, PayrollRun $run): array
    {
        $prev = Payslip::query()->where('employee_id', $slip->employee_id)->where('id', '!=', $slip->id)
            ->whereHas('run', fn ($query) => $query->where('status', 'finalised')->where('tax_year', $run->tax_year)->whereKeyNot($run->id))->get();
        $sum = fn (string $f) => round((float) $prev->sum($f) + (float) $slip->{$f}, 2);

        return ['gross' => $sum('gross'), 'taxable' => $sum('taxable_income'), 'paye' => $sum('paye'), 'uif' => $sum('uif_employee'),
            'net' => $sum('net'), 'retirement' => $sum('retirement'), 'fringe' => $sum('fringe_benefits')];
    }

    public function finalise(PayrollRun $run, ?User $by): PayrollRun
    {
        if ($run->status === 'finalised') {
            throw ValidationException::withMessages(['status' => 'Already finalised.']);
        }
        $slips = $run->payslips()->with(['lines.payItem', 'employee'])->get();
        if ($slips->isEmpty()) {
            throw ValidationException::withMessages(['status' => 'This run has no payslips. Recalculate it first.']);
        }
        if ($neg = $slips->first(fn ($s) => $s->net < 0)) {
            throw ValidationException::withMessages(['status' => $neg->employee?->name.' has negative net pay. Fix their deductions first.']);
        }

        $lines = $this->journalLines($slips);
        $event = 'final-'.(JournalEntry::query()->where('source_type', PayrollRun::class)->where('source_id', $run->id)->count() + 1);

        return DB::transaction(function () use ($run, $lines, $by, $event, $slips) {
            $entry = $this->ledger->post(['date' => $run->pay_date, 'reference' => 'Payroll '.$run->label(), 'memo' => 'Payroll '.$run->label(),
                'source_event' => $event], $lines, $run, $by);
            $run->update(['status' => 'finalised', 'journal_entry_id' => $entry->id, 'finalised_by' => $by?->id]);
            // Loans fully recovered are settled; leavers come off the payroll.
            foreach (Loan::query()->where('status', 'active')->whereIn('employee_id', $slips->pluck('employee_id'))->get() as $loan) {
                if ($loan->balance() <= 0.004) {
                    $loan->update(['status' => 'settled']);
                }
            }
            foreach ($slips->where('is_final', true) as $s) {
                $s->employee?->update(['is_active' => false]);
            }
            \App\Services\Hr\ExpenseClaimService::payrollFinalised(PayrollInput::query()->where('payroll_run_id', $run->id)->pluck('id')->all(), true);

            return $run->fresh(['payslips.employee', 'taxTable']);
        });
    }

    /** @param  Collection<int, Payslip>  $slips */
    public function journalLines(Collection $slips): array
    {
        $acc = fn (string $key) => Account::system($key)->id;
        $agg = [];
        $add = function (int $account, ?int $cc, float $debit, float $credit, string $desc) use (&$agg) {
            $k = $account.'|'.($cc ?? 0).'|'.($debit > 0 ? 'd' : 'c');
            $agg[$k] ??= ['account_id' => $account, 'cost_centre_id' => $cc, 'debit' => 0, 'credit' => 0, 'description' => $desc];
            $agg[$k]['debit'] += $debit;
            $agg[$k]['credit'] += $credit;
        };
        foreach ($slips as $s) {
            $cc = $s->cost_centre_id;
            foreach ($s->lines as $l) {
                $item = $l->payItem;
                match ($l->category) {
                    'earning', 'allowance' => $add($item?->expense_account_id ?: $acc('salaries'), $cc, $l->amount, 0, 'Salaries & wages'),
                    'company_contribution' => [
                        $add($item?->expense_account_id ?: $acc($item?->deduction_type === 'medical' ? 'employer_medical' : 'employer_retirement'), $cc, $l->amount, 0, $item?->name ?? 'Company contributions'),
                        $add($item?->liability_account_id ?: $acc('payroll_deductions'), null, 0, $l->amount, $item?->name ?? 'Company contributions'),
                    ],
                    'deduction' => $add($l->loan_id ? $acc('staff_loans') : ($item?->liability_account_id ?: $acc('payroll_deductions')), null, 0, $l->amount,
                        $l->loan_id ? 'Staff loan recoveries' : ($item?->name ?? 'Deductions')),
                    default => null, // fringe benefits are taxed but not paid in cash
                };
            }
            $add($acc('employer_contributions'), $cc, $s->uif_employer + $s->sdl, 0, 'Employer UIF & SDL');
            $add($acc('paye_payable'), null, 0, $s->paye, 'PAYE');
            $add($acc('uif_payable'), null, 0, $s->uif_employee + $s->uif_employer, 'UIF (employee + employer)');
            $add($acc('sdl_payable'), null, 0, $s->sdl, 'SDL');
            $add($acc('salaries_payable'), null, 0, $s->net, 'Net salaries payable');
        }

        return array_values(array_map(fn ($l) => ['account_id' => $l['account_id'], 'cost_centre_id' => $l['cost_centre_id'],
            'debit' => round($l['debit'], 2), 'credit' => round($l['credit'], 2), 'description' => $l['description']], $agg));
    }

    /** Undo a finalised run (a mistake found before salaries were paid): voids its journal so it can be recalculated. */
    public function reopen(PayrollRun $run): PayrollRun
    {
        if ($run->status !== 'finalised') {
            throw ValidationException::withMessages(['status' => 'Only a finalised run can be reopened.']);
        }
        if ($run->salaries_paid_at) {
            throw ValidationException::withMessages(['status' => 'Salaries for this run were recorded as paid. Undo the salary payment first.']);
        }

        return DB::transaction(function () use ($run) {
            if ($run->journal) {
                $this->ledger->void($run->journal);
            }
            $run->update(['status' => 'draft', 'journal_entry_id' => null, 'finalised_by' => null]);
            foreach ($run->payslips()->with('employee')->where('is_final', true)->get() as $s) {
                $s->employee?->update(['is_active' => true]);
            }
            Loan::query()->where('status', 'settled')->whereHas('recoveries.payslip', fn ($query) => $query->where('payroll_run_id', $run->id))
                ->update(['status' => 'active']);
            \App\Services\Hr\ExpenseClaimService::payrollFinalised(PayrollInput::query()->where('payroll_run_id', $run->id)->pluck('id')->all(), false);

            return $run->fresh();
        });
    }

    /** Net pay leaves the bank: Dr Net salaries payable / Cr bank. */
    public function recordSalaryPayment(PayrollRun $run, int $bankAccountId, string $date, ?User $by): PayrollRun
    {
        if ($run->status !== 'finalised') {
            throw ValidationException::withMessages(['status' => 'Finalise the run before recording the salary payment.']);
        }
        if ($run->salaries_paid_at) {
            throw ValidationException::withMessages(['status' => 'Already recorded as paid.']);
        }
        $event = 'paid-'.(JournalEntry::query()->where('source_type', PayrollRun::class)->where('source_id', $run->id)->count() + 1);

        return DB::transaction(function () use ($run, $bankAccountId, $date, $by, $event) {
            $entry = $this->ledger->post(['date' => $date, 'reference' => 'Salaries '.$run->label(), 'memo' => 'Net salaries paid', 'source_event' => $event], [
                ['account_id' => Account::system('salaries_payable')->id, 'debit' => $run->total_net, 'description' => 'Net salaries paid'],
                ['account_id' => $bankAccountId, 'credit' => $run->total_net, 'description' => 'Net salaries paid'],
            ], $run, $by);
            $run->update(['salaries_paid_at' => now(), 'payment_entry_id' => $entry->id]);

            return $run->fresh();
        });
    }

    public function undoSalaryPayment(PayrollRun $run): PayrollRun
    {
        return DB::transaction(function () use ($run) {
            if ($run->paymentEntry) {
                $this->ledger->void($run->paymentEntry);
            }
            $run->update(['salaries_paid_at' => null, 'payment_entry_id' => null]);

            return $run->fresh();
        });
    }

    /**
     * Terminate an employee: last day + UIF reason, with the final-pay inputs (leave pay-out days, notice pay, severance with
     * the tax from the SARS directive). The final payslip is the run whose period contains the last day.
     */
    public function terminate(Employee $e, array $d, ?User $by): Employee
    {
        $last = Carbon::parse($d['last_day'])->startOfDay();
        if ($e->start_date && $last->lt($e->start_date)) {
            throw ValidationException::withMessages(['last_day' => 'The last day is before the start date.']);
        }

        return DB::transaction(function () use ($e, $d, $last, $by) {
            $e->update(['end_date' => $last->toDateString(), 'termination_reason' => $d['reason'], 'termination_note' => $d['note'] ?? null]);
            $add = function (string $code, array $values) use ($e, $last, $by) {
                $item = PayItem::byCode($code);
                if ($item) {
                    PayrollInput::query()->create($values + ['employee_id' => $e->id, 'pay_item_id' => $item->id, 'kind' => 'item',
                        'effective_date' => $last->toDateString(), 'notes' => 'Termination', 'created_by' => $by?->id]);
                }
            };
            if ((float) ($d['leave_days'] ?? 0) > 0) {
                $add('LEAVEPAY', ['quantity' => (float) $d['leave_days']]);
                // The days paid out come off the annual leave balance.
                if ($annual = \App\Models\Hr\LeaveType::byCode('ANNUAL')) {
                    \App\Models\Hr\LeaveAdjustment::query()->create(['employee_id' => $e->id, 'leave_type_id' => $annual->id, 'date' => $last->toDateString(),
                        'days' => -round((float) $d['leave_days'], 2), 'kind' => 'payout', 'reason' => 'Paid out on termination', 'created_by' => $by?->id]);
                }
            }
            if ((float) ($d['notice_pay'] ?? 0) > 0) {
                $add('NOTICE', ['amount' => (float) $d['notice_pay']]);
            }
            if ((float) ($d['severance'] ?? 0) > 0) {
                $add('SEVER', ['amount' => (float) $d['severance'], 'tax_amount' => (float) ($d['severance_tax'] ?? 0)]);
            }
            // If the run for that period is still a draft, refresh it.
            $run = PayrollRun::query()->where('frequency', $e->pay_frequency)->where('status', 'draft')
                ->whereDate('period_start', '<=', $last->toDateString())->whereDate('period_end', '>=', $last->toDateString())->first();
            if ($run) {
                PayrollInput::query()->whereNull('payroll_run_id')->where('employee_id', $e->id)->update(['payroll_run_id' => $run->id]);
                $this->recalculateEmployee($run, $e->fresh());
            }

            return $e->fresh();
        });
    }

    /** Bank payment file (CSV): one row per employee paid by EFT. */
    public function bankFile(PayrollRun $run): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Beneficiary name', 'Bank', 'Branch code', 'Account number', 'Account type', 'Amount', 'Reference', 'Employee no.']);
        foreach ($run->payslips()->with('employee')->get()->sortBy(fn ($s) => $s->employee?->name) as $s) {
            $e = $s->employee;
            if (! $e || ($e->payment_method ?? 'eft') !== 'eft' || $s->net <= 0) {
                continue;
            }
            fputcsv($out, [$e->bank_account_holder ?: $e->name, $e->bank_name, $e->bank_branch_code, $e->bank_account_number,
                $e->bank_account_type ?: 'cheque', number_format($s->net, 2, '.', ''), mb_substr('SALARY '.$run->period, 0, 20), $e->employee_number]);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /** Payroll register (CSV): every payslip with its earnings, deductions and statutory amounts. */
    public function registerCsv(PayrollRun $run): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Employee no.', 'Employee', 'Department', 'Basic', 'Allowances', 'Gross (cash)', 'Fringe benefits', 'Taxable', 'PAYE', 'UIF (employee)',
            'Retirement', 'Other deductions', 'Net pay', 'UIF (employer)', 'SDL', 'Company contributions', 'ETI', 'Cost to company']);
        foreach ($run->payslips()->with(['employee', 'department'])->get()->sortBy(fn ($s) => $s->employee?->name) as $s) {
            fputcsv($out, [$s->employee?->employee_number, $s->employee?->name, $s->department?->name, $s->basic_salary, $s->allowances, $s->gross,
                $s->fringe_benefits, $s->taxable_income, $s->paye, $s->uif_employee, $s->retirement, $s->other_deductions, $s->net, $s->uif_employer,
                $s->sdl, $s->employer_contributions, $s->eti, round($s->gross + $s->uif_employer + $s->sdl + $s->employer_contributions, 2)]);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /** Per-employee differences against the previous finalised run of the same frequency. */
    public function variance(PayrollRun $run): array
    {
        $prev = PayrollRun::query()->where('frequency', $run->frequency)->where('status', 'finalised')->whereKeyNot($run->id)
            ->whereDate('period_end', '<', $run->period_start?->toDateString() ?? $run->pay_date->toDateString())->orderByDesc('period_end')->first();
        if (! $prev) {
            return [];
        }
        $before = $prev->payslips()->get()->keyBy('employee_id');
        $out = [];
        foreach ($run->payslips()->with('employee')->get() as $s) {
            $b = $before->get($s->employee_id);
            $out[$s->employee_id] = ['previous_net' => $b?->net, 'previous_gross' => $b?->gross, 'net_change' => $b ? round($s->net - $b->net, 2) : null,
                'new' => ! $b];
        }

        return $out;
    }

    /** EMP201 figures for one pay run (see PayrollCompliance::emp201 for the whole month). */
    public function emp201(PayrollRun $run): array
    {
        return app(\App\Services\Payroll\PayrollCompliance::class)->emp201($run->pay_date->format('Y-m'));
    }
}
