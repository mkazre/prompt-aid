<?php

namespace App\Services\Payroll;

use App\Http\Controllers\Accounting\PrintController;
use App\Models\Accounting\Payslip;
use App\Support\Pdf\SimplePdf;

/** A payslip as a PDF (optionally opened with the employee's ID / passport number). */
class PayslipPdf
{
    public function render(Payslip $p, ?string $password = null): string
    {
        $p->loadMissing(['employee.department', 'employee.position', 'run', 'lines']);
        $c = app(PrintController::class)->company();
        $e = $p->employee;
        $run = $p->run;
        $m = fn ($v) => 'R '.number_format((float) $v, 2, '.', ' ');
        $red = [0.816, 0.129, 0.110];
        $grey = [0.42, 0.42, 0.44];
        $pdf = (new SimplePdf)->addPage();
        $L = 40;
        $R = SimplePdf::WIDTH - 40;

        $pdf->text($L, 52, $c['company_name'] ?: 'Prompt Aid', 16, true, $red);
        $y = 66;
        foreach (array_filter(explode("\n", (string) $c['company_address'])) as $line) {
            $pdf->text($L, $y, trim($line), 8.5, false, $grey);
            $y += 11;
        }
        $pdf->text($R, 52, 'PAYSLIP', 18, true, [0.06, 0.06, 0.07], 'right');
        $pdf->text($R, 68, $run->label(), 10, true, [0.06, 0.06, 0.07], 'right');
        $pdf->text($R, 81, 'Paid '.$run->pay_date->format('j M Y').($p->is_final ? ' · Final pay' : ''), 9, false, $grey, 'right');

        $top = max($y, 92) + 8;
        $pdf->rect($L, $top, $R - $L, 64, [0.97, 0.97, 0.97]);
        $pdf->text($L + 12, $top + 18, $e?->name ?? '', 12, true);
        $pdf->text($L + 12, $top + 32, trim(($e?->job_title ?: $e?->position?->title).($e?->department ? ' · '.$e->department->name : ''), ' ·'), 9, false, $grey);
        $pdf->text($L + 12, $top + 46, trim('Employee no. '.($e?->employee_number ?? '—').($e?->tax_number ? '   ·   Tax no. '.$e->tax_number : '')), 9, false, $grey);
        $mid = $L + ($R - $L) / 2 + 20;
        $pdf->text($mid, $top + 18, 'Tax year '.($run->tax_year ?? ''), 9, false, $grey);
        if ($e?->bank_name) {
            $pdf->text($mid, $top + 32, 'Paid into '.$e->bank_name.($e->bank_account_number ? ' ···'.substr((string) $e->bank_account_number, -4) : ''), 9, false, $grey);
        }
        if ($p->hours_worked !== null) {
            $pdf->text($mid, $top + 46, 'Hours worked '.rtrim(rtrim(number_format($p->hours_worked, 2), '0'), '.'), 9, false, $grey);
        }

        $y = $top + 90;
        $colW = ($R - $L - 20) / 2;
        $section = function (float $x, float $y, string $title, iterable $rows, string $totalLabel, float $total) use ($pdf, $colW, $m) {
            $pdf->text($x, $y, strtoupper($title), 8, true, [0.42, 0.42, 0.44]);
            $pdf->line($x, $y + 5, $x + $colW, $y + 5, 0.8, [0.8, 0.8, 0.8]);
            $y += 18;
            foreach ($rows as [$label, $amount]) {
                $pdf->text($x, $y, mb_strimwidth($label, 0, 48, '…'), 9);
                $pdf->text($x + $colW, $y, $m($amount), 9, false, [0.06, 0.06, 0.07], 'right');
                $y += 14;
            }
            $pdf->line($x, $y - 8, $x + $colW, $y - 8);
            $pdf->text($x, $y + 4, $totalLabel, 9.5, true);
            $pdf->text($x + $colW, $y + 4, $m($total), 9.5, true, [0.06, 0.06, 0.07], 'right');

            return $y + 22;
        };
        $earn = $p->lines->whereIn('category', ['earning', 'allowance'])->map(fn ($l) => [$l->name, $l->amount]);
        $ded = collect([['PAYE (income tax)', $p->paye], ['UIF', $p->uif_employee]])
            ->concat($p->lines->where('category', 'deduction')->map(fn ($l) => [$l->name, $l->amount]))->filter(fn ($r) => $r[1] > 0);
        $y1 = $section($L, $y, 'Earnings', $earn, 'Total earnings', $p->gross);
        $y2 = $section($L + $colW + 20, $y, 'Deductions', $ded, 'Total deductions', $p->total_deductions ?: ($p->paye + $p->uif_employee + $p->retirement + $p->other_deductions));
        $y = max($y1, $y2);

        $fringe = $p->lines->where('category', 'fringe_benefit')->map(fn ($l) => [$l->name.' (taxable, not paid)', $l->amount]);
        $er = collect([['UIF (employer)', $p->uif_employer], ['SDL', $p->sdl]])->concat($p->lines->where('category', 'company_contribution')->map(fn ($l) => [$l->name, $l->amount]))
            ->filter(fn ($r) => $r[1] > 0);
        $y1 = $fringe->isNotEmpty() ? $section($L, $y, 'Fringe benefits', $fringe, 'Total fringe benefits', $fringe->sum(fn ($r) => $r[1])) : $y;
        $y2 = $section($L + $colW + 20, $y, 'Company contributions', $er, 'Total', $er->sum(fn ($r) => $r[1]));
        $y = max($y1, $y2) + 4;

        $pdf->rect($L, $y, $R - $L, 40, [0.816, 0.129, 0.110]);
        $pdf->text($L + 14, $y + 25, 'NET PAY', 12, true, [1, 1, 1]);
        $pdf->text($R - 14, $y + 26, $m($p->net), 16, true, [1, 1, 1], 'right');
        $y += 62;

        $ytd = $p->ytd ?? [];
        if ($ytd) {
            $pdf->text($L, $y, 'YEAR TO DATE', 8, true, $grey);
            $y += 14;
            $x = $L;
            foreach (['Gross' => $ytd['gross'] ?? 0, 'Taxable' => $ytd['taxable'] ?? 0, 'PAYE' => $ytd['paye'] ?? 0, 'UIF' => $ytd['uif'] ?? 0, 'Net pay' => $ytd['net'] ?? 0] as $k => $v) {
                $pdf->text($x, $y, $k, 8, false, $grey);
                $pdf->text($x, $y + 12, $m($v), 9.5, true);
                $x += ($R - $L) / 5;
            }
            $y += 34;
        }
        $w = $p->workings ?? [];
        $fmtDays = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $leaveBits = [];
        foreach ($w['leave_taken'] ?? [] as $k => $v) {
            $leaveBits[] = $k.' taken '.$fmtDays($v);
        }
        foreach ($w['leave_balances'] ?? [] as $k => $v) {
            $leaveBits[] = $k.' balance '.$fmtDays($v).' days';
        }
        if ($leaveBits) {
            $y = $pdf->paragraph($L, $y, $R - $L, 'Leave: '.implode(' · ', $leaveBits).'.', 8.5, false, [0.2, 0.2, 0.2]) + 4;
        }
        $pdf->paragraph($L, $y, $R - $L, 'PAYE: '.($w['periods_per_year'] ?? 12).' pay periods a year · annual taxable income '.$m($w['annual_taxable_income'] ?? 0)
            .' after retirement fund deductions of '.$m($w['retirement_deduction_annual'] ?? 0).' · rebates '.$m($w['rebates'] ?? 0)
            .(($w['medical_credits_period'] ?? 0) > 0 ? ' · medical tax credits '.$m($w['medical_credits_period']).' this period' : '')
            .(($w['paye_irregular'] ?? 0) > 0 ? ' · tax on irregular payments '.$m($w['paye_irregular']) : '').'.', 7.5, false, $grey);
        $pdf->text($L, SimplePdf::HEIGHT - 30, 'This payslip is confidential. Queries: '.(\App\Models\Accounting\AccountingSetting::current()->payroll_contact_email ?: $c['company_email']), 7.5, false, $grey);

        return $pdf->output($password, 'Payslip '.$run->label().' — '.($e?->name ?? ''));
    }
}
