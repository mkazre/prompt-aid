<?php

namespace App\Services\Payroll;

use App\Models\Accounting\Account;
use App\Models\Accounting\PayItem;
use Illuminate\Support\Facades\Schema;

/**
 * The standard South African pay items with their SARS IRP5 source codes and tax treatment.
 * Idempotent: adds missing items only; admins can rename, re-map accounts and add their own.
 */
class PayItemCatalogue
{
    // code, name, category, calc_type, multiplier, default %, taxable %, irregular, uif, sdl, deduction_type, irp5, fringe irp5, expense key, liability key, sort
    public const ITEMS = [
        ['BASIC', 'Basic salary', 'earning', 'fixed', 1, null, 100, false, true, true, null, '3601', null, 'salaries', null, 1],
        ['OT15', 'Overtime (1.5×)', 'earning', 'hours_x_rate', 1.5, null, 100, false, true, true, null, '3601', null, 'salaries', null, 10],
        ['OT20', 'Overtime — Sunday (2×)', 'earning', 'hours_x_rate', 2, null, 100, false, true, true, null, '3601', null, 'salaries', null, 11],
        ['PUBHOL', 'Public holiday worked (2×)', 'earning', 'hours_x_rate', 2, null, 100, false, true, true, null, '3601', null, 'salaries', null, 12],
        ['NIGHT', 'Night shift allowance', 'allowance', 'fixed', 1, null, 100, false, true, true, null, '3713', null, 'salaries', null, 20],
        ['BONUS', 'Bonus / 13th cheque', 'earning', 'fixed', 1, null, 100, true, true, true, null, '3605', null, 'salaries', null, 30],
        ['COMM', 'Commission', 'earning', 'fixed', 1, null, 100, false, false, true, null, '3606', null, 'salaries', null, 31],
        ['BACKPAY', 'Back pay', 'earning', 'fixed', 1, null, 100, true, true, true, null, '3601', null, 'salaries', null, 32],
        ['LEAVEPAY', 'Leave pay-out', 'earning', 'days_x_rate', 1, null, 100, true, true, true, null, '3605', null, 'salaries', null, 33],
        ['PUBHOL1', 'Public holiday worked (extra 1×)', 'earning', 'hours_x_rate', 1, null, 100, false, true, true, null, '3601', null, 'salaries', null, 12],
        ['LEAVE', 'Leave pay (paid leave taken)', 'earning', 'days_x_rate', 1, null, 100, false, true, true, null, '3601', null, 'salaries', null, 13],
        ['UNPAID', 'Unpaid leave', 'earning', 'days_x_rate', -1, null, 100, false, true, true, null, '3601', null, 'salaries', null, 14],
        ['NOTICE', 'Notice pay', 'earning', 'fixed', 1, null, 100, true, true, true, null, '3601', null, 'salaries', null, 34],
        ['SEVER', 'Severance benefit (tax per directive)', 'earning', 'fixed', 1, null, 100, true, false, false, null, '3901', null, 'salaries', null, 35],
        ['ALLOW', 'Taxable allowance', 'allowance', 'fixed', 1, null, 100, false, true, true, null, '3713', null, 'salaries', null, 40],
        ['TRAVEL', 'Travel allowance (80% taxable)', 'allowance', 'fixed', 1, null, 80, false, true, true, null, '3701', null, 'salaries', null, 41],
        ['CELL', 'Cellphone allowance', 'allowance', 'fixed', 1, null, 100, false, true, true, null, '3713', null, 'salaries', null, 42],
        ['TOOL', 'Tool / uniform allowance', 'allowance', 'fixed', 1, null, 100, false, true, true, null, '3713', null, 'salaries', null, 43],
        ['SUBS', 'Subsistence allowance (non-taxable)', 'allowance', 'fixed', 1, null, 0, false, false, false, null, '3704', null, 'salaries', null, 44],
        ['REIMB', 'Reimbursive travel (non-taxable)', 'allowance', 'fixed', 1, null, 0, false, false, false, null, '3702', null, 'salaries', null, 45],
        ['EXPCLAIM', 'Expense claim reimbursement', 'allowance', 'fixed', 1, null, 0, false, false, false, null, null, null, 'claims_payable', null, 46],
        ['CAR', 'Company car (fringe benefit)', 'fringe_benefit', 'percent_of_value', 1, 3.5, 80, false, false, true, null, '3802', null, null, null, 50],
        ['LOANFB', 'Low-interest loan (fringe benefit)', 'fringe_benefit', 'fixed', 1, null, 100, false, false, true, null, '3806', null, null, null, 51],
        ['FRINGE', 'Other fringe benefit', 'fringe_benefit', 'fixed', 1, null, 100, false, false, true, null, '3801', null, null, null, 52],
        ['PENSION', 'Pension fund (employee)', 'deduction', 'fixed', 1, null, 100, false, false, false, 'pension', '4001', null, null, 'retirement_payable', 60],
        ['PROVIDENT', 'Provident fund (employee)', 'deduction', 'fixed', 1, null, 100, false, false, false, 'provident', '4003', null, null, 'retirement_payable', 61],
        ['RA', 'Retirement annuity', 'deduction', 'fixed', 1, null, 100, false, false, false, 'retirement_annuity', '4006', null, null, 'payroll_deductions', 62],
        ['MEDICAL', 'Medical aid (employee)', 'deduction', 'fixed', 1, null, 100, false, false, false, 'medical', '4005', null, null, 'medical_payable', 63],
        ['UNION', 'Union fees', 'deduction', 'fixed', 1, null, 100, false, false, false, 'union', null, null, null, 'payroll_deductions', 64],
        ['GARNISHEE', 'Garnishee order', 'deduction', 'fixed', 1, null, 100, false, false, false, 'garnishee', null, null, null, 'payroll_deductions', 65],
        ['INSURE', 'Income protection / funeral cover', 'deduction', 'fixed', 1, null, 100, false, false, false, 'income_protection', null, null, null, 'payroll_deductions', 66],
        ['LOAN', 'Staff loan repayment', 'deduction', 'fixed', 1, null, 100, false, false, false, 'loan', null, null, null, 'staff_loans', 67],
        ['ADVANCE', 'Salary advance recovery', 'deduction', 'fixed', 1, null, 100, false, false, false, 'advance', null, null, null, 'staff_loans', 68],
        ['DEDUCT', 'Other deduction', 'deduction', 'fixed', 1, null, 100, false, false, false, 'other', null, null, null, 'payroll_deductions', 69],
        ['ERPENSION', 'Pension fund (company)', 'company_contribution', 'fixed', 1, null, 100, false, false, true, 'pension', '4472', '3817', 'employer_retirement', 'retirement_payable', 80],
        ['ERPROVIDENT', 'Provident fund (company)', 'company_contribution', 'fixed', 1, null, 100, false, false, true, 'provident', '4473', '3817', 'employer_retirement', 'retirement_payable', 81],
        ['ERMEDICAL', 'Medical aid (company)', 'company_contribution', 'fixed', 1, null, 100, false, false, true, 'medical', '4474', '3810', 'employer_medical', 'medical_payable', 82],
    ];

    public static function ensure(): void
    {
        if (! Schema::hasTable('acc_pay_items')) {
            return;
        }
        foreach (self::ITEMS as [$code, $name, $cat, $calc, $mult, $pct, $taxable, $irregular, $uif, $sdl, $dtype, $irp5, $fringe, $exp, $liab, $sort]) {
            if (PayItem::query()->where('code', $code)->exists()) {
                continue;
            }
            PayItem::query()->create([
                'code' => $code, 'name' => $name, 'category' => $cat, 'calc_type' => $calc, 'multiplier' => $mult, 'default_percent' => $pct,
                'taxable_percent' => $taxable, 'is_irregular' => $irregular, 'uif_applies' => $uif, 'sdl_applies' => $sdl,
                'coida_applies' => in_array($cat, ['earning', 'allowance'], true) && $taxable > 0 && ! in_array($code, ['SEVER', 'LEAVEPAY', 'NOTICE'], true),
                'deduction_type' => $dtype, 'irp5_code' => $irp5, 'fringe_irp5_code' => $fringe,
                'expense_account_id' => $exp ? Account::systemId($exp) : null, 'liability_account_id' => $liab ? Account::systemId($liab) : null,
                'is_system' => true, 'sort' => $sort,
            ]);
        }
    }
}
