<?php

namespace App\Services\Payroll;

use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Models\Accounting\PayItem;
use App\Models\Accounting\PayrollInput;
use App\Models\Accounting\PayrollTaxTable;
use App\Models\Hr\Loan;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * One employee's payslip for one pay period, the way SARS's employer guide describes it:
 *
 *  - Regular remuneration is annualised (× periods per year), retirement contributions are deducted within the 27.5% /
 *    annual cap, tax is worked out on the annual figure less rebates (age at the end of the tax year) and divided back
 *    to the period; medical scheme fees tax credits reduce it.
 *  - Irregular payments (bonuses, back pay, leave pay-outs) use SARS's annual-payment method: tax on (annual regular
 *    + payment) less tax on annual regular, all in the period it is paid.
 *  - Lump sums with a SARS directive (e.g. severance) are taxed at the directive amount, entered as an input.
 *  - UIF 1% + 1% to the ceiling; SDL 1% when the employer is liable; ETI for qualifying young employees.
 *  - Fringe benefits (company car, low-interest loans, company contributions) are taxed but not paid in cash.
 */
class PayslipCalculator
{
    /**
     * @param  Collection<int, PayrollInput>  $inputs  once-off inputs for this employee and period
     * @return array{slip: array<string,mixed>, lines: array<int, array<string,mixed>>}
     */
    public function calculate(Employee $e, string $frequency, Carbon $start, Carbon $end, Carbon $payDate, PayrollTaxTable $t,
        Collection $inputs, bool $sdlLiable, AccountingSetting $s, ?int $runId = null): array
    {
        $P = Employee::PERIODS_PER_YEAR[$frequency] ?? 12;
        $items = PayItem::query()->get()->keyBy('id');
        $byCode = $items->keyBy('code');
        $warnings = [];
        $lines = [];

        // ---- Days worked in the period (for starters / leavers and for hourly / daily staff) ----
        $from = $e->start_date && $e->start_date->gt($start) ? $e->start_date->copy() : $start->copy();
        $to = $e->end_date && $e->end_date->lt($end) ? $e->end_date->copy() : $end->copy();
        $periodDays = self::workingDays($start, $end, (float) $e->days_per_week);
        $workedDays = $to->lt($from) ? 0 : self::workingDays($from, $to, (float) $e->days_per_week);
        $ratio = $periodDays > 0 ? min($workedDays / $periodDays, 1) : 1;
        $isFinal = $e->end_date && $e->end_date->betweenIncluded($start, $end);

        // ---- Basic pay ----
        $hours = null;
        $days = null;
        $basis = $e->pay_basis ?? 'salary';
        if ($basis === 'hourly') {
            $hoursInput = $inputs->where('kind', 'hours');
            $hours = $hoursInput->isNotEmpty() ? (float) $hoursInput->sum('quantity') : round((float) $e->hours_per_day * $workedDays, 2);
            $basic = round($hours * (float) $e->hourly_rate, 2);
            $lines[] = $this->line($byCode['BASIC'] ?? null, 'Basic pay ('.self::num($hours).' hours)', $basic, $hours, (float) $e->hourly_rate);
        } elseif ($basis === 'daily') {
            $daysInput = $inputs->where('kind', 'days');
            $days = $daysInput->isNotEmpty() ? (float) $daysInput->sum('quantity') : (float) $workedDays;
            $basic = round($days * (float) $e->daily_rate, 2);
            $lines[] = $this->line($byCode['BASIC'] ?? null, 'Basic pay ('.self::num($days).' days)', $basic, $days, (float) $e->daily_rate);
        } else {
            $basic = round((float) $e->basic_salary * $ratio, 2);
            $label = $ratio < 1 ? 'Basic salary ('.$workedDays.' of '.$periodDays.' working days)' : 'Basic salary';
            $lines[] = $this->line($byCode['BASIC'] ?? null, $label, $basic);
            $days = (float) $workedDays;
        }
        if ($basic <= 0 && $basis === 'salary') {
            $warnings[] = 'Basic salary is zero.';
        }

        // ---- Leave taken in the period ----
        // Unpaid leave comes off the pay; staff paid from timesheets (hours / days entered) get paid leave added instead.
        $leaveSvc = app(\App\Services\Hr\LeaveService::class);
        $leave = $leaveSvc->inPeriod($e, $from, $to);
        $fromSheets = ($basis === 'hourly' && $inputs->where('kind', 'hours')->isNotEmpty()) || ($basis === 'daily' && $inputs->where('kind', 'days')->isNotEmpty());
        if ($leave['unpaid'] > 0 && ! $fromSheets && ($item = $byCode['UNPAID'] ?? null)) {
            $deduct = min(round($leave['unpaid'] * $e->dailyRate(), 2), $basic);
            $lines[] = $this->line($item, 'Unpaid leave ('.self::num($leave['unpaid']).' '.($leave['unpaid'] == 1 ? 'day' : 'days').')', -$deduct, $leave['unpaid'], round($e->dailyRate(), 2));
        }
        if ($leave['paid'] > 0 && $fromSheets && ($item = $byCode['LEAVE'] ?? null)) {
            $lines[] = $this->line($item, 'Leave pay ('.self::num($leave['paid']).' '.($leave['paid'] == 1 ? 'day' : 'days').')', round($leave['paid'] * $e->dailyRate(), 2), $leave['paid'], round($e->dailyRate(), 2));
        }
        $leaveBalances = [];
        foreach (\App\Models\Hr\LeaveType::query()->where('is_active', true)->whereIn('accrual', ['monthly', 'sick_cycle'])->orderBy('sort')->get() as $lt) {
            $leaveBalances[$lt->name] = $leaveSvc->balance($e, $lt, $to)['available'];
        }

        // ---- Recurring pay items ----
        $recurring = $e->payItems()->with('payItem')->get()->filter(fn ($r) => $r->payItem && $r->payItem->is_active
            && (! $r->starts_on || $r->starts_on->lte($end)) && (! $r->ends_on || $r->ends_on->gte($start)));
        foreach ($recurring as $r) {
            $item = $r->payItem;
            $amount = $this->amountFor($item, $e, $basic, $P, $r->amount, $r->quantity, $r->percent, $r->basis_value);
            // Recurring earnings / allowances follow the days worked for a starter or leaver.
            if (in_array($item->category, ['earning', 'allowance'], true) && $item->calc_type === 'fixed' && $ratio < 1) {
                $amount = round($amount * $ratio, 2);
            }
            $lines[] = $this->line($item, $item->name.($r->reference ? ' · '.$r->reference : ''), $amount, $r->quantity, null);
        }

        // ---- Once-off inputs for this period ----
        $taxOverride = 0.0;
        foreach ($inputs as $in) {
            if ($in->kind === 'tax_override') {
                $taxOverride += (float) $in->tax_amount + (float) $in->amount;

                continue;
            }
            if ($in->kind !== 'item' || ! ($item = $items->get($in->pay_item_id))) {
                continue;
            }
            $amount = $this->amountFor($item, $e, $basic, $P, $in->amount, $in->quantity, null, null);
            $lines[] = $this->line($item, $item->name.($in->notes ? ' · '.$in->notes : ''), $amount, $in->quantity, null);
            if ((float) $in->tax_amount > 0) {
                $taxOverride += (float) $in->tax_amount;
            }
        }

        // ---- Staff loans & advances ----
        $official = (float) ($t->official_interest_rate ?? 0);
        $loans = Loan::query()->where('employee_id', $e->id)->where('status', 'active')
            ->whereDate('issued_on', '<=', $end->toDateString())->get();
        $totalLoanBalance = 0.0;
        foreach ($loans as $loan) {
            $balance = $loan->balance($runId);
            $totalLoanBalance += $balance;
            $starts = $loan->first_deduction_on ?? $loan->issued_on;
            if ($balance > 0 && $starts->lte($end)) {
                $item = $byCode[$loan->kind === 'advance' ? 'ADVANCE' : 'LOAN'] ?? null;
                $amount = round(min($loan->instalment, $balance), 2);
                $l = $this->line($item, ($loan->kind === 'advance' ? 'Salary advance recovery' : 'Staff loan repayment').' (balance '.number_format($balance - $amount, 2, '.', ' ').')', $amount);
                $l['loan_id'] = $loan->id;
                $lines[] = $l;
            }
        }
        // Low- or interest-free loans above R3 000 are a taxable fringe benefit: balance × (official rate − rate charged).
        if ($totalLoanBalance > 3000 && $official > 0 && ($fb = $byCode['LOANFB'] ?? null)) {
            $benefit = 0.0;
            foreach ($loans->where('kind', 'loan') as $loan) {
                $benefit += $loan->balance($runId) * max($official - $loan->interest_rate, 0) / 100 / $P;
            }
            if ($benefit >= 0.01) {
                $lines[] = $this->line($fb, $fb->name, round($benefit, 2));
            }
        }

        $lines = array_values(array_filter($lines, fn ($l) => abs($l['amount']) >= 0.005));

        // ---- Totals by type ----
        $cash = $fringe = $deductions = $employer = $regularTaxable = $irregularTaxable = 0.0;
        $retirementEe = $retirementEr = $uifRem = $sdlRem = 0.0;
        $hasMedical = false;
        $allowances = 0.0;
        $reimbursements = 0.0; // non-taxable cash that isn't remuneration (expense claims): left out of ETI
        foreach ($lines as &$l) {
            $item = $l['pay_item_id'] ? $items->get($l['pay_item_id']) : null;
            $cat = $l['category'];
            $directive = $item?->code === 'SEVER';
            if (in_array($cat, ['earning', 'allowance', 'fringe_benefit'], true)) {
                $taxable = $directive ? 0 : round($l['amount'] * (float) ($item?->taxable_percent ?? 100) / 100, 2);
                $l['taxable_amount'] = $taxable;
                if ($cat === 'fringe_benefit') {
                    $fringe += $l['amount'];
                } else {
                    $cash += $l['amount'];
                    if ($cat === 'allowance') {
                        $allowances += $l['amount'];
                        if ($item && (float) $item->taxable_percent <= 0 && ! $item->irp5_code) {
                            $reimbursements += $l['amount'];
                        }
                    }
                }
                if ($l['is_irregular']) {
                    $irregularTaxable += $taxable;
                } else {
                    $regularTaxable += $taxable;
                }
                if (($item?->uif_applies ?? true) && $cat !== 'fringe_benefit') {
                    $uifRem += $l['amount'];
                }
                if ($item?->sdl_applies ?? true) {
                    $sdlRem += $l['amount'];
                }
            } elseif ($cat === 'company_contribution') {
                $employer += $l['amount'];
                // The company's contribution is a taxable fringe benefit to the employee (3817 / 3810)…
                $l['taxable_amount'] = $l['amount'];
                $regularTaxable += $l['amount'];
                $fringe += $l['amount'];
                if ($item?->sdl_applies ?? true) {
                    $sdlRem += $l['amount'];
                }
                // …and, for retirement funds, deemed to be contributed by the employee (deductible within the cap).
                if (in_array($item?->deduction_type, PayItem::RETIREMENT, true)) {
                    $retirementEr += $l['amount'];
                }
                if ($item?->deduction_type === 'medical') {
                    $hasMedical = true;
                }
            } elseif ($cat === 'deduction') {
                $deductions += $l['amount'];
                if (in_array($item?->deduction_type, PayItem::RETIREMENT, true)) {
                    $retirementEe += $l['amount'];
                }
                if ($item?->deduction_type === 'medical') {
                    $hasMedical = true;
                }
            }
        }
        unset($l);
        if ($lines && collect($lines)->contains(fn ($l) => ($items->get($l['pay_item_id'])?->code) === 'SEVER') && $taxOverride <= 0) {
            $warnings[] = 'Severance is included without the tax from the SARS directive — add a "Tax per SARS directive" input.';
        }

        // ---- PAYE ----
        $taxYearEnd = $t->ends_on ?? $payDate;
        $age = $e->ageOn($taxYearEnd);
        if (! $e->date_of_birth) {
            $warnings[] = 'No date of birth — age rebates (65+ / 75+) can\'t be applied.';
        }
        $retirementAnnual = ($retirementEe + $retirementEr) * $P;
        $capBase = $regularTaxable * $P + $irregularTaxable;
        $retirementDeductible = round(min($retirementAnnual, $capBase * $t->retirement_cap_percent / 100, $t->retirement_cap_annual), 2);
        $annualRegular = max(round($regularTaxable * $P - $retirementDeductible, 2), 0);
        $members = $hasMedical ? max((int) $e->medical_aid_members, 1) : 0;
        $mtc = round($t->medicalCreditsMonthly($members) * 12 / $P, 2);

        if (($e->tax_status ?? 'normal') === 'directive' && $e->tax_directive_percent !== null) {
            $payeRegular = round(($regularTaxable - $retirementDeductible / $P) * $e->tax_directive_percent / 100, 2);
            $payeIrregular = round($irregularTaxable * $e->tax_directive_percent / 100, 2);
            $mtcUsed = 0;
            $taxOnRegularAnnual = null;
        } else {
            $taxOnRegularAnnual = $t->taxAfterRebates($annualRegular, $age);
            $regularPeriodTax = round($taxOnRegularAnnual / $P, 2);
            $payeRegular = max($regularPeriodTax - $mtc, 0);
            $mtcLeft = max($mtc - $regularPeriodTax, 0);
            $payeIrregular = 0.0;
            $mtcUsed = round($mtc - $mtcLeft, 2);
            if ($irregularTaxable > 0) {
                $irregularTax = round($t->taxAfterRebates($annualRegular + $irregularTaxable, $age) - $taxOnRegularAnnual, 2);
                $payeIrregular = max($irregularTax - $mtcLeft, 0);
                $mtcUsed = round($mtcUsed + min($mtcLeft, $irregularTax), 2);
            }
        }
        $paye = max(round($payeRegular + $payeIrregular + $taxOverride, 2), 0);

        // ---- UIF ----
        $uifCeiling = round($t->uif_monthly_ceiling * 12 / $P, 2);
        $uifBase = min($uifRem, $uifCeiling);
        $uif = ($e->uif_exempt || ($e->employment_type ?? '') === 'contractor') ? 0 : round($uifBase * $t->uif_rate / 100, 2);

        // ---- SDL ----
        $sdl = ($sdlLiable && ! $e->sdl_exempt) ? round($sdlRem * $t->sdl_rate / 100, 2) : 0;

        // ---- ETI ----
        $eti = 0.0;
        $etiNote = null;
        if ($s->eti_enabled && ! $e->eti_excluded) {
            [$eti, $etiNote] = $this->eti($e, $t, $end, $cash - $reimbursements, $P, $hours);
        }

        // ---- Net pay ----
        $net = round($cash - $deductions - $paye - $uif, 2);
        if ($net < 0) {
            $warnings[] = 'Net pay is negative ('.number_format($net, 2, '.', ' ').'). Reduce deductions or the loan instalment before finalising.';
        }
        if (($e->payment_method ?? 'eft') === 'eft' && (! $e->bank_account_number || ! $e->bank_branch_code)) {
            $warnings[] = 'Bank details are incomplete — net pay can\'t go on the bank file.';
        }
        if (! $e->tax_number && ($paye > 0 || $regularTaxable * $P > 0)) {
            $warnings[] = 'No SARS income tax number (needed on the IRP5).';
        }
        if (($e->id_type ?? 'sa_id') === 'sa_id' && $e->id_number && ! Employee::validSaId($e->id_number)) {
            $warnings[] = 'The SA ID number fails the check-digit test.';
        }
        if (($e->id_type ?? 'sa_id') === 'sa_id' && ! $e->id_number) {
            $warnings[] = 'No ID number.';
        }
        $minWage = (float) ($t->minimum_wage_hourly ?? 0);
        if ($minWage > 0 && $e->hourlyRate() > 0 && $e->hourlyRate() + 0.005 < $minWage && ($e->employment_type ?? '') !== 'contractor') {
            $warnings[] = 'Pays R'.number_format($e->hourlyRate(), 2).' an hour — below the national minimum wage of R'.number_format($minWage, 2).'.';
        }
        if ($e->work_permit_expiry && $e->work_permit_expiry->lt($end)) {
            $warnings[] = 'Work permit expired on '.$e->work_permit_expiry->format('j M Y').'.';
        }

        foreach ($lines as $i => &$l) {
            $l['sort'] = ['earning' => 100, 'allowance' => 200, 'fringe_benefit' => 300, 'deduction' => 400, 'company_contribution' => 500][$l['category']] + $i;
        }
        unset($l);

        $retirementDeductionTotal = round($retirementEe, 2);

        return [
            'slip' => [
                'employee_id' => $e->id, 'basic_salary' => $basic, 'allowances' => round($allowances, 2), 'gross' => round($cash, 2),
                'cash_earnings' => round($cash, 2), 'fringe_benefits' => round($fringe, 2),
                'taxable_income' => round($regularTaxable + $irregularTaxable, 2),
                'retirement' => $retirementDeductionTotal, 'other_deductions' => round($deductions - $retirementDeductionTotal, 2),
                'total_deductions' => round($deductions + $paye + $uif, 2),
                'paye' => $paye, 'uif_employee' => $uif, 'uif_employer' => $uif, 'sdl' => $sdl, 'eti' => $eti,
                'employer_contributions' => round($employer, 2), 'uif_remuneration' => round($uifBase, 2), 'sdl_remuneration' => round($sdlRem, 2),
                'net' => $net, 'hours_worked' => $hours, 'days_worked' => $days, 'is_final' => (bool) $isFinal,
                'cost_centre_id' => $e->effectiveCostCentreId(), 'department_id' => $e->department_id,
                'warnings' => $warnings,
                'workings' => [
                    'tax_year' => $t->label, 'frequency' => $frequency, 'periods_per_year' => $P, 'age' => $age,
                    'regular_taxable_period' => round($regularTaxable, 2), 'irregular_taxable' => round($irregularTaxable, 2),
                    'retirement_contributions_annual' => round($retirementAnnual, 2), 'retirement_deduction_annual' => $retirementDeductible,
                    'annual_taxable_income' => $annualRegular, 'tax_on_annual' => $taxOnRegularAnnual,
                    'tax_before_rebates' => $t->annualTax($annualRegular), 'rebates' => $t->rebatesForAge($age),
                    'medical_members' => $members, 'medical_credits_period' => $mtc, 'mtc_applied' => $mtcUsed,
                    'paye_regular' => round($payeRegular, 2), 'paye_irregular' => round($payeIrregular, 2), 'tax_directive' => round($taxOverride, 2),
                    'uif_base' => round($uifBase, 2), 'uif_ceiling' => $uifCeiling, 'sdl_liable' => $sdlLiable,
                    'eti_note' => $etiNote, 'working_days' => $periodDays, 'days_worked' => $workedDays,
                    'leave_taken' => $leave['by_type'], 'leave_balances' => $leaveBalances,
                    // kept for the older payslip view
                    'medical_credits_monthly' => $t->medicalCreditsMonthly($members), 'annual_paye' => round(($payeRegular + $payeIrregular) * $P, 2),
                ],
            ],
            'lines' => $lines,
        ];
    }

    /** ETI for the period, scaled from the monthly rules; returns [amount, note]. */
    private function eti(Employee $e, PayrollTaxTable $t, Carbon $end, float $remuneration, int $P, ?float $hours): array
    {
        $age = $e->ageOn($end);
        if ($age === null || $age < 18 || $age > 29) {
            return [0, null];
        }
        if (! in_array($e->id_type ?? 'sa_id', ['sa_id', 'asylum'], true)) {
            return [0, 'Not eligible: needs an SA ID or asylum seeker permit.'];
        }
        $joined = $e->group_join_date ?? $e->start_date;
        if (! $joined || $joined->lt(Carbon::parse('2013-10-01'))) {
            return [0, $joined ? 'Not eligible: employed before 1 October 2013.' : null];
        }
        $month = (int) $joined->copy()->startOfMonth()->diffInMonths($end->copy()->startOfMonth()) + 1;
        if ($month > 24) {
            return [0, 'ETI period (24 months) has ended.'];
        }
        $monthlyRem = $remuneration * $P / 12;
        $monthlyHours = $hours !== null ? $hours * $P / 12 : (float) $e->hours_per_day * (float) $e->days_per_week * 52 / 12;
        $minWage = (float) ($t->minimum_wage_hourly ?? 0);
        if ($minWage > 0 && $monthlyHours > 0 && $monthlyRem / $monthlyHours + 0.005 < $minWage) {
            return [0, 'Not eligible: paid below the minimum wage.'];
        }
        // Fewer than 160 hours in the month: gross up to 160 hours, then scale the incentive back down.
        if ($monthlyHours > 0 && $monthlyHours < 160) {
            $monthly = $t->etiMonthly($monthlyRem * 160 / $monthlyHours, $month) * $monthlyHours / 160;
        } else {
            $monthly = $t->etiMonthly($monthlyRem, $month);
        }

        return [round($monthly * 12 / $P, 2), 'Qualifying month '.$month.' of 24'];
    }

    private function amountFor(PayItem $item, Employee $e, float $basic, int $P, ?float $amount, ?float $qty, ?float $percent, ?float $value): float
    {
        $pct = $percent ?? $item->default_percent ?? 0;

        return round(match ($item->calc_type) {
            'hours_x_rate' => (float) $qty * $e->hourlyRate() * $item->multiplier,
            'days_x_rate' => (float) $qty * $e->dailyRate() * $item->multiplier,
            'percent_of_basic' => $basic * $pct / 100,
            'percent_of_value' => (float) $value * $pct / 100 * 12 / $P,
            default => (float) $amount,
        }, 2);
    }

    private function line(?PayItem $item, string $name, float $amount, ?float $qty = null, ?float $rate = null): array
    {
        return [
            'pay_item_id' => $item?->id, 'loan_id' => null, 'category' => $item?->category ?? 'earning', 'code' => $item?->code,
            'name' => mb_substr($name, 0, 250), 'quantity' => $qty, 'rate' => $rate, 'amount' => round($amount, 2), 'taxable_amount' => 0,
            'irp5_code' => $item?->irp5_code, 'is_irregular' => (bool) ($item?->is_irregular ?? false),
        ];
    }

    /** Working days between two dates (inclusive): Mon–Fri, plus Saturday for 6-day weeks and Sunday for 7-day weeks. */
    public static function workingDays(Carbon $from, Carbon $to, float $daysPerWeek = 5): int
    {
        $n = 0;
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
            $dow = $d->dayOfWeekIso; // 1 Mon … 7 Sun
            if ($dow <= 5 || ($dow === 6 && $daysPerWeek >= 5.5) || ($dow === 7 && $daysPerWeek >= 6.5)) {
                $n++;
            }
        }

        return $n;
    }

    private static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
