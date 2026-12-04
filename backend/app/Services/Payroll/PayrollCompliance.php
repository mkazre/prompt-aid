<?php

namespace App\Services\Payroll;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\PayrollRun;
use App\Models\Accounting\PayrollTaxTable;
use App\Models\Accounting\Payslip;
use App\Models\Hr\Position;
use App\Models\User;
use App\Services\Accounting\Ledger;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** SARS / Department of Employment & Labour returns built from finalised payroll runs. */
class PayrollCompliance
{
    public const EMP201_SOURCE = 'emp201';

    /** @return Collection<int, Payslip> finalised payslips with a pay date between two dates */
    public function slips(string $from, string $to): Collection
    {
        return Payslip::query()->with(['employee.position', 'lines.payItem', 'run'])
            ->whereHas('run', fn ($query) => $query->where('status', 'finalised')->whereDate('pay_date', '>=', $from)->whereDate('pay_date', '<=', $to))
            ->get();
    }

    /** First month of the six-month reconciliation period that contains $month (March or September). */
    private function halfStart(Carbon $m): Carbon
    {
        $y = $m->year;
        if ($m->month >= 3 && $m->month <= 8) {
            return Carbon::create($y, 3, 1);
        }

        return $m->month >= 9 ? Carbon::create($y, 9, 1) : Carbon::create($y - 1, 9, 1);
    }

    /**
     * EMP201 for a month ("YYYY-MM"): every finalised run paid in that month. Unused ETI carries forward within the same
     * six-month reconciliation period (March–August, September–February) and is reset at the end of it.
     */
    public function emp201(string $month): array
    {
        $m = Carbon::parse($month.'-01');
        $calc = function (Carbon $mm) {
            $slips = $this->slips($mm->copy()->startOfMonth()->toDateString(), $mm->copy()->endOfMonth()->toDateString());

            return ['paye' => round($slips->sum('paye'), 2), 'uif' => round($slips->sum('uif_employee') + $slips->sum('uif_employer'), 2),
                'sdl' => round($slips->sum('sdl'), 2), 'eti' => round($slips->sum('eti'), 2), 'slips' => $slips];
        };
        $carry = 0.0;
        for ($c = $this->halfStart($m); $c->lt($m->copy()->startOfMonth()); $c->addMonth()) {
            $x = $calc($c);
            $available = $carry + $x['eti'];
            $carry = round($available - min($available, $x['paye']), 2);
        }
        $x = $calc($m);
        $available = round($carry + $x['eti'], 2);
        $utilised = round(min($available, $x['paye']), 2);
        $due = $m->copy()->addMonth()->day(7);
        while ($due->isWeekend()) {
            $due->subDay();
        }
        $payable = round($x['paye'] - $utilised + $x['uif'] + $x['sdl'], 2);
        $paid = JournalEntry::query()->where('source_type', self::EMP201_SOURCE)->where('source_id', (int) $m->format('Ym'))
            ->where('status', '!=', 'void')->latest('id')->first();

        return [
            'period' => $m->format('Y-m'), 'label' => $m->format('F Y'),
            'paye' => $x['paye'], 'uif' => $x['uif'], 'sdl' => $x['sdl'],
            'eti_calculated' => $x['eti'], 'eti_brought_forward' => round($carry, 2), 'eti_available' => $available, 'eti_utilised' => $utilised,
            'eti_carried_forward' => round($available - $utilised, 2),
            'total' => $payable, 'due_date' => $due->toDateString(), 'employees' => $x['slips']->pluck('employee_id')->unique()->count(),
            'eti_employees' => $x['slips']->where('eti', '>', 0)->map(fn ($s) => ['name' => $s->employee?->name, 'eti' => $s->eti, 'note' => $s->workings['eti_note'] ?? null])->values()->all(),
            'paid_entry' => $paid?->number, 'paid_on' => $paid?->date?->toDateString(),
        ];
    }

    /** Pay SARS for a month: Dr PAYE / UIF / SDL payable; Cr bank (amount paid) and Cr ETI income (ETI used). */
    public function recordSarsPayment(string $month, int $bankAccountId, string $date, ?User $by): JournalEntry
    {
        $e = $this->emp201($month);
        if ($e['paid_entry']) {
            throw ValidationException::withMessages(['month' => 'The '.$e['label'].' EMP201 payment is already recorded ('.$e['paid_entry'].').']);
        }
        if ($e['paye'] + $e['uif'] + $e['sdl'] <= 0) {
            throw ValidationException::withMessages(['month' => 'Nothing is payable for '.$e['label'].'.']);
        }
        $key = (int) Carbon::parse($month.'-01')->format('Ym');
        $n = JournalEntry::query()->where('source_type', self::EMP201_SOURCE)->where('source_id', $key)->count() + 1;

        return app(Ledger::class)->post([
            'date' => $date, 'reference' => 'EMP201 '.$e['label'], 'memo' => 'SARS payroll taxes '.$e['label'],
            'source_type' => self::EMP201_SOURCE, 'source_id' => $key, 'source_event' => 'paid-'.$n,
        ], [
            ['account_id' => Account::system('paye_payable')->id, 'debit' => $e['paye'], 'description' => 'PAYE'],
            ['account_id' => Account::system('uif_payable')->id, 'debit' => $e['uif'], 'description' => 'UIF'],
            ['account_id' => Account::system('sdl_payable')->id, 'debit' => $e['sdl'], 'description' => 'SDL'],
            ['account_id' => Account::system('eti_income')->id, 'credit' => $e['eti_utilised'], 'description' => 'Employment Tax Incentive used'],
            ['account_id' => $bankAccountId, 'credit' => $e['total'], 'description' => 'Paid to SARS'],
        ], null, $by);
    }

    /** Tax years that have finalised payroll. */
    public function taxYears(): array
    {
        return PayrollRun::query()->where('status', 'finalised')->whereNotNull('tax_year')->distinct()->orderByDesc('tax_year')->pluck('tax_year', 'tax_year')->all()
            ?: PayrollTaxTable::query()->orderByDesc('starts_on')->pluck('label', 'label')->all();
    }

    /**
     * IRP5 / IT3(a) data for a tax year. Interim (bi-annual) certificates cover March–August only.
     *
     * @return array<int, array<string,mixed>>
     */
    public function certificates(string $taxYear, bool $interim = false): array
    {
        $t = PayrollTaxTable::query()->where('label', $taxYear)->first();
        if (! $t) {
            return [];
        }
        $from = $t->starts_on->toDateString();
        $to = $interim ? $t->starts_on->copy()->addMonths(6)->subDay()->toDateString() : $t->ends_on->toDateString();
        $s = AccountingSetting::current();
        $year = $t->ends_on->year;
        $out = [];
        foreach ($this->slips($from, $to)->groupBy('employee_id') as $empId => $slips) {
            /** @var Employee $e */
            $e = $slips->first()->employee;
            if (! $e) {
                continue;
            }
            $codes = [];
            $add = function (?string $code, float $amount) use (&$codes) {
                if ($code && abs($amount) >= 0.005) {
                    $codes[$code] = round(($codes[$code] ?? 0) + $amount, 2);
                }
            };
            $nonTaxable = 0.0;
            $taxable = 0.0;
            foreach ($slips as $slip) {
                foreach ($slip->lines as $l) {
                    $item = $l->payItem;
                    if (in_array($l->category, ['earning', 'allowance', 'fringe_benefit'], true)) {
                        $add($l->irp5_code ?: '3601', $l->amount);
                        if ((float) ($item?->taxable_percent ?? 100) <= 0) {
                            $nonTaxable += $l->amount;
                        } else {
                            $taxable += $l->amount;
                        }
                    } elseif ($l->category === 'company_contribution') {
                        $add($item?->fringe_irp5_code, $l->amount);   // the fringe benefit (3817 / 3810)
                        $add($l->irp5_code, $l->amount);              // the contribution (4472 / 4473 / 4474)
                        $taxable += $l->amount;
                    } elseif ($l->category === 'deduction' && $l->irp5_code) {
                        $add($l->irp5_code, $l->amount);
                    }
                }
            }
            // Employer retirement contributions are also deemed paid by the employee (4001 / 4003).
            foreach (['4472' => '4001', '4473' => '4003'] as $er => $ee) {
                if (isset($codes[$er])) {
                    $add($ee, $codes[$er]);
                }
            }
            $paye = round($slips->sum('paye'), 2);
            $uif = round($slips->sum('uif_employee') + $slips->sum('uif_employer'), 2);
            $sdl = round($slips->sum('sdl'), 2);
            $mtc = round($slips->sum(fn ($x) => (float) ($x->workings['mtc_applied'] ?? 0)), 2);
            $codes['3696'] = round($nonTaxable, 2);
            $codes['3697'] = round($taxable, 2);
            $codes['3698'] = 0.0;
            $codes['3699'] = round($taxable, 2);
            if ($mtc > 0) {
                $codes['4116'] = $mtc;
            }
            $codes['4102'] = $paye;
            $codes['4141'] = $uif;
            $codes['4142'] = $sdl;
            $codes['4149'] = round($paye + $uif + $sdl, 2);
            ksort($codes);

            $start = $e->start_date && $e->start_date->gt($t->starts_on) ? $e->start_date : $t->starts_on;
            $end = $e->end_date && $e->end_date->lt(Carbon::parse($to)) ? $e->end_date : Carbon::parse($to);
            $isIrp5 = $paye > 0;
            $out[] = [
                'employee' => $e, 'type' => $isIrp5 ? 'IRP5' : 'IT3(a)',
                'number' => mb_substr(preg_replace('/\D/', '', (string) $s->paye_reference) ?: '0000000000', 0, 10).$year.str_pad((string) $empId, 6, '0', STR_PAD_LEFT).($interim ? 'I' : ''),
                'reason' => $isIrp5 ? null : ($taxable <= 0 ? '04' : '02'), // 02 = below the tax threshold, 04 = non-taxable earnings
                'year' => $year, 'period_from' => $start->toDateString(), 'period_to' => $end->toDateString(),
                'periods_in_year' => Employee::PERIODS_PER_YEAR[$e->pay_frequency ?? 'monthly'] ?? 12,
                'periods_worked' => $slips->count(), 'codes' => $codes, 'paye' => $paye, 'gross' => round($taxable + $nonTaxable, 2),
                'frequency' => $e->pay_frequency ?? 'monthly',
            ];
        }
        usort($out, fn ($a, $b) => strcmp((string) $a['employee']->last_name.$a['employee']->name, (string) $b['employee']->last_name.$b['employee']->name));

        return $out;
    }

    /**
     * EMP501 reconciliation figures: EMP201s declared vs certificates issued.
     */
    public function emp501(string $taxYear, bool $interim = false): array
    {
        $t = PayrollTaxTable::query()->where('label', $taxYear)->first();
        if (! $t) {
            return [];
        }
        $months = [];
        $end = $interim ? $t->starts_on->copy()->addMonths(5) : $t->ends_on->copy()->startOfMonth();
        for ($m = $t->starts_on->copy(); $m->lte($end); $m->addMonth()) {
            $months[] = $this->emp201($m->format('Y-m'));
        }
        $certs = $this->certificates($taxYear, $interim);

        return [
            'months' => $months,
            'declared' => ['paye' => round(array_sum(array_column($months, 'paye')), 2), 'uif' => round(array_sum(array_column($months, 'uif')), 2),
                'sdl' => round(array_sum(array_column($months, 'sdl')), 2), 'eti' => round(array_sum(array_column($months, 'eti_utilised')), 2)],
            'certificates' => ['count' => count($certs), 'irp5' => count(array_filter($certs, fn ($c) => $c['type'] === 'IRP5')),
                'paye' => round(array_sum(array_map(fn ($c) => $c['codes']['4102'] ?? 0, $certs)), 2),
                'gross' => round(array_sum(array_column($certs, 'gross')), 2)],
        ];
    }

    /**
     * e@syFile Employer import file (CSV of code,value pairs, one record per line) for the EMP501 reconciliation.
     * Import it into e@syFile Employer, which validates every field before submission.
     */
    public function easyFile(string $taxYear, bool $interim = false, bool $test = false): string
    {
        $s = AccountingSetting::current();
        $company = app(\App\Http\Controllers\Accounting\PrintController::class)->company();
        $certs = $this->certificates($taxYear, $interim);
        $t = PayrollTaxTable::query()->where('label', $taxYear)->firstOrFail();
        $periodEnd = $interim ? $t->starts_on->copy()->addMonths(5) : $t->ends_on;
        $q = fn ($v) => '"'.str_replace('"', '', (string) $v).'"';
        $rec = fn (array $pairs) => implode(',', array_map(fn ($k, $v) => $k.','.$v, array_keys($pairs), $pairs));
        $digits = fn ($v) => preg_replace('/\D/', '', (string) $v);
        $lines = [];
        $codeSum = 0;
        $amountSum = 0.0;

        $emp = [
            '2010' => $q($company['company_name'] ?: 'Prompt Aid'), '2015' => $q($test ? 'TEST' : 'LIVE'), '2020' => $digits($s->paye_reference),
        ];
        if ($s->sdl_reference) {
            $emp['2022'] = $q(strtoupper((string) $s->sdl_reference));
        }
        if ($s->uif_reference) {
            $emp['2024'] = $q(strtoupper((string) $s->uif_reference));
        }
        $emp += [
            '2025' => $q($s->payroll_contact_name ?: 'Payroll'), '2026' => $digits($s->payroll_contact_phone ?: $company['company_phone']),
            '2027' => $q($s->payroll_contact_email ?: $company['company_email']), '2028' => $q('In-house'),
            '2030' => $t->ends_on->year, '2031' => $periodEnd->format('Ym'), '2035' => $q($s->sic_code ?: ''),
            '2063' => $q(mb_substr((string) $company['company_address'], 0, 35)), '2064' => $q(''), '2066' => $q(''), '2080' => $digits(''),
        ];
        $lines[] = $rec($emp + ['9999' => '']);

        foreach ($certs as $c) {
            /** @var Employee $e */
            $e = $c['employee'];
            $r = [
                '3010' => $q($c['number']), '3015' => $q($c['type'] === 'IRP5' ? 'IRP5' : 'IT3(a)'),
                '3020' => $q(($e->id_type ?? 'sa_id') === 'sa_id' && $e->id_number ? 'A' : 'B'), '3025' => $c['year'],
                '3030' => $q($e->last_name ?: $e->name), '3040' => $q($e->first_name ?: $e->name), '3050' => $q($e->initials ?: ''),
            ];
            if (($e->id_type ?? 'sa_id') === 'sa_id' && $e->id_number) {
                $r['3060'] = $digits($e->id_number);
            } elseif ($e->passport_number) {
                $r['3070'] = $q($e->passport_number);
                $r['3075'] = $q($e->passport_country ?: '');
            }
            if ($e->date_of_birth) {
                $r['3080'] = $e->date_of_birth->format('Ymd');
            }
            if ($e->tax_number) {
                $r['3100'] = $digits($e->tax_number);
            }
            if ($e->email || $e->personal_email) {
                $r['3125'] = $q($e->personal_email ?: $e->email);
            }
            if ($e->phone) {
                $r['3138'] = $digits($e->phone);
            }
            $r['3160'] = $q($e->employee_number ?: $e->id);
            $r['3170'] = Carbon::parse($c['period_from'])->format('Ymd');
            $r['3180'] = Carbon::parse($c['period_to'])->format('Ymd');
            $r['3200'] = number_format($c['periods_in_year'], 4, '.', '');
            $r['3210'] = number_format($c['periods_worked'], 4, '.', '');
            $r['3211'] = $q(mb_substr((string) $e->residential_address, 0, 35));
            $r['3217'] = $q($e->residential_postal_code ?: '');
            $r['3240'] = $e->payment_method === 'eft' ? (['cheque' => 1, 'savings' => 2, 'transmission' => 3][$e->bank_account_type ?? 'cheque'] ?? 1) : 0;
            if ($e->payment_method === 'eft' && $e->bank_account_number) {
                $r['3241'] = $digits($e->bank_account_number);
                $r['3242'] = $digits($e->bank_branch_code);
                $r['3243'] = $q($e->bank_name ?: '');
                $r['3245'] = $q($e->bank_account_holder ?: $e->name);
                $r['3246'] = ['own' => 1, 'joint' => 2, 'third_party' => 3][$e->bank_relationship ?? 'own'] ?? 1;
            }
            foreach ($c['codes'] as $code => $amount) {
                // Income (36xx–39xx) in whole rands; deductions and taxes (4xxx) in rands and cents.
                $r[(string) $code] = (int) $code < 4000 ? (string) (int) round($amount) : number_format($amount, 2, '.', '');
                $codeSum += (int) $code;
                $amountSum += (int) $code < 4000 ? round($amount) : $amount;
            }
            if ($c['reason']) {
                $r['4150'] = $q($c['reason']);
            }
            $lines[] = $rec($r + ['9999' => '']);
        }
        $lines[] = $rec(['6010' => count($certs), '6020' => $codeSum, '6030' => number_format($amountSum, 2, '.', ''), '9999' => '']);

        return implode("\r\n", $lines)."\r\n";
    }

    /** UIF monthly declaration (uFiling): every employee paid in the month, with UIF remuneration and contributions. */
    public function uifDeclaration(string $month): array
    {
        $m = Carbon::parse($month.'-01');
        $rows = [];
        foreach ($this->slips($m->copy()->startOfMonth()->toDateString(), $m->copy()->endOfMonth()->toDateString())->groupBy('employee_id') as $slips) {
            $e = $slips->first()->employee;
            $ended = $e->end_date && $e->end_date->lte($m->copy()->endOfMonth());
            $rows[] = [
                'employee' => $e, 'id_number' => ($e->id_type ?? 'sa_id') === 'sa_id' ? $e->id_number : null, 'other_number' => $e->passport_number,
                'surname' => $e->last_name ?: $e->name, 'first_names' => $e->first_name ?: $e->name, 'date_of_birth' => $e->date_of_birth?->toDateString(),
                'start_date' => $e->start_date?->toDateString(), 'end_date' => $ended ? $e->end_date->toDateString() : null,
                'status' => $ended ? ($e->termination_reason ?: '06') : '01',
                'non_contributor_reason' => $e->uif_exempt ? ($e->uif_exempt_reason ?: 'Exempt') : null,
                'gross' => round($slips->sum('gross'), 2), 'uif_remuneration' => round($slips->sum('uif_remuneration'), 2),
                'contribution' => round($slips->sum('uif_employee') + $slips->sum('uif_employer'), 2),
                'hours' => round($slips->sum(fn ($s) => (float) ($s->hours_worked ?? ((float) $e->hours_per_day * (float) ($s->days_worked ?? 0)))), 2),
            ];
        }
        usort($rows, fn ($a, $b) => strcmp((string) $a['surname'], (string) $b['surname']));

        return $rows;
    }

    public function uifCsv(string $month): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['ID number', 'Passport / other number', 'Surname', 'First names', 'Date of birth', 'Employment start', 'Employment end',
            'Employment status code', 'Non-contributor reason', 'Gross remuneration', 'UIF remuneration', 'UIF contribution (1% + 1%)', 'Hours worked']);
        foreach ($this->uifDeclaration($month) as $r) {
            fputcsv($out, [$r['id_number'], $r['other_number'], $r['surname'], $r['first_names'], $r['date_of_birth'], $r['start_date'], $r['end_date'],
                $r['status'], $r['non_contributor_reason'], $r['gross'], $r['uif_remuneration'], $r['contribution'], $r['hours']]);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /**
     * Employment equity workforce profile (EEA2) as at a date, and income differentials (EEA4) for a reporting period.
     * Also used for the Workplace Skills Plan headcount.
     */
    public function equity(string $asAt, string $from, string $to): array
    {
        $groups = ['african', 'coloured', 'indian', 'white'];
        $blank = fn () => ['male' => array_fill_keys($groups, 0), 'female' => array_fill_keys($groups, 0), 'foreign_male' => 0, 'foreign_female' => 0, 'total' => 0];
        $levels = Position::LEVELS + ['unassigned' => 'No occupational level set'];
        $profile = array_fill_keys(array_keys($levels), null);
        $disabled = array_fill_keys(array_keys($levels), null);
        $income = array_fill_keys(array_keys($levels), null);
        foreach ($profile as $k => $_) {
            $profile[$k] = $blank();
            $disabled[$k] = $blank();
            $income[$k] = $blank();
        }
        $temporary = $blank();
        $place = function (array &$row, Employee $e, float|int $value = 1) use ($groups) {
            $g = $e->gender === 'female' ? 'female' : 'male';
            if (($e->citizenship ?? 'sa_citizen') === 'foreign_national') {
                $row['foreign_'.$g] += $value;
            } else {
                $row[$g][in_array($e->race, $groups, true) ? $e->race : 'african'] += $value;
            }
            $row['total'] += $value;
        };
        $staff = Employee::query()->with('position')
            ->where(fn ($query) => $query->whereNull('start_date')->orWhereDate('start_date', '<=', $asAt))
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $asAt))->get();
        $missing = 0;
        foreach ($staff as $e) {
            $lvl = $e->position?->occupational_level ?: 'unassigned';
            if (! $e->gender || (! $e->race && ($e->citizenship ?? 'sa_citizen') !== 'foreign_national')) {
                $missing++;
            }
            if (in_array($e->employment_type, ['temporary', 'casual'], true)) {
                $place($temporary, $e);

                continue;
            }
            $place($profile[$lvl], $e);
            if ($e->has_disability) {
                $place($disabled[$lvl], $e);
            }
        }
        foreach ($this->slips($from, $to)->groupBy('employee_id') as $slips) {
            $e = $slips->first()->employee;
            $lvl = $e->position?->occupational_level ?: 'unassigned';
            $place($income[$lvl], $e, round($slips->sum('gross') + $slips->sum('fringe_benefits'), 2));
        }

        return ['levels' => $levels, 'profile' => $profile, 'disabled' => $disabled, 'temporary' => $temporary, 'income' => $income,
            'headcount' => $staff->count(), 'missing_demographics' => $missing,
            'age_bands' => $staff->groupBy(fn ($e) => match (true) { ($a = $e->ageOn($asAt)) === null => 'Unknown', $a < 35 => 'Under 35', $a <= 55 => '35–55', default => 'Over 55' })->map->count()->all()];
    }

    /** COIDA Return of Earnings for an assessment year (March–February): earnings per employee, capped at the ceiling. */
    public function coida(string $taxYear): array
    {
        $t = PayrollTaxTable::query()->where('label', $taxYear)->first();
        if (! $t) {
            return ['rows' => [], 'total' => 0, 'capped_total' => 0, 'ceiling' => null, 'from' => null, 'to' => null];
        }
        $ceiling = $t->coida_earnings_ceiling ?: null;
        $rows = [];
        foreach ($this->slips($t->starts_on->toDateString(), $t->ends_on->toDateString())->groupBy('employee_id') as $slips) {
            $e = $slips->first()->employee;
            $earn = round($slips->sum(fn ($s) => $s->lines->filter(fn ($l) => in_array($l->category, ['earning', 'allowance'], true) && ($l->payItem?->coida_applies ?? true))->sum('amount')), 2);
            $rows[] = ['employee' => $e, 'earnings' => $earn, 'capped' => $ceiling ? min($earn, $ceiling) : $earn, 'months' => $slips->count()];
        }
        usort($rows, fn ($a, $b) => strcmp((string) $a['employee']->name, (string) $b['employee']->name));

        return ['rows' => $rows, 'total' => round(array_sum(array_column($rows, 'earnings')), 2),
            'capped_total' => round(array_sum(array_column($rows, 'capped')), 2), 'ceiling' => $ceiling,
            'from' => $t->starts_on->toDateString(), 'to' => $t->ends_on->toDateString(), 'employees' => count($rows)];
    }

    /** UI-19 data for a terminated employee: remuneration and hours for each of the last 13 months. */
    public function ui19(Employee $e): array
    {
        $end = $e->end_date ?? now();
        $months = [];
        for ($i = 12; $i >= 0; $i--) {
            $m = $end->copy()->startOfMonth()->subMonths($i);
            $slips = Payslip::query()->where('employee_id', $e->id)->whereHas('run', fn ($query) => $query->where('status', 'finalised')
                ->whereDate('pay_date', '>=', $m->toDateString())->whereDate('pay_date', '<=', $m->copy()->endOfMonth()->toDateString()))->get();
            if ($slips->isNotEmpty()) {
                $months[] = ['month' => $m->format('M Y'), 'remuneration' => round($slips->sum('uif_remuneration'), 2), 'gross' => round($slips->sum('gross'), 2),
                    'hours' => round($slips->sum(fn ($s) => (float) ($s->hours_worked ?? ((float) $e->hours_per_day * (float) ($s->days_worked ?? 0)))), 2)];
            }
        }

        return ['employee' => $e, 'months' => $months, 'reason' => Employee::TERMINATION_REASONS[$e->termination_reason ?? ''] ?? null];
    }

    public static function csv(array $header, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $header);
        foreach ($rows as $r) {
            fputcsv($out, $r);
        }
        rewind($out);

        return stream_get_contents($out);
    }
}
