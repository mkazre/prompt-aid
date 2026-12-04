<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\PayrollTaxTable;
use App\Models\Accounting\TaxRate;
use Illuminate\Support\Facades\Schema;

/**
 * Default chart of accounts for Prompt Aid — a South African healthcare marketplace that collects patient payments
 * online, keeps commission and patient fees, and pays providers (doctors, practices, pharmacies, labs, drivers).
 *
 * Idempotent: only fills in what is missing, so it is safe on a live system and re-runs on every deploy.
 * Admins can add, rename and archive accounts; accounts with a system_key are used by automatic postings and can be
 * renamed but not archived.
 */
class ChartOfAccounts
{
    // code, name, type, subtype, system_key
    public const ACCOUNTS = [
        // Assets
        ['1000', 'Business Current Account', 'asset', 'bank', 'bank_main'],
        ['1010', 'Savings / Call Account', 'asset', 'bank', null],
        ['1050', 'Petty Cash', 'asset', 'bank', null],
        ['1060', 'Payment Gateway Clearing (PayFast / Paystack / Ozow)', 'asset', 'bank', 'gateway_clearing'],
        ['1100', 'Accounts Receivable (Debtors)', 'asset', 'receivable', 'ar'],
        ['1150', 'Amounts Owed by Providers (cash collected)', 'asset', 'current_asset', null],
        ['1160', 'Staff Loans & Advances', 'asset', 'current_asset', 'staff_loans'],
        ['1200', 'Prepayments & Deposits Paid', 'asset', 'current_asset', null],
        ['1300', 'VAT Input', 'asset', 'vat_input', 'vat_input'],
        ['1500', 'Computer Equipment', 'asset', 'fixed_asset', null],
        ['1510', 'Office Equipment', 'asset', 'fixed_asset', null],
        ['1520', 'Furniture & Fittings', 'asset', 'fixed_asset', null],
        ['1530', 'Vehicles (Shuttle Fleet)', 'asset', 'fixed_asset', null],
        ['1540', 'Medical Equipment', 'asset', 'fixed_asset', null],
        ['1550', 'Software & App Development (capitalised)', 'asset', 'fixed_asset', null],
        ['1590', 'Accumulated Depreciation & Amortisation', 'asset', 'fixed_asset', 'accumulated_depreciation'],

        // Liabilities
        ['2000', 'Accounts Payable (Creditors)', 'liability', 'payable', 'ap'],
        ['2050', 'Provider Balances Payable', 'liability', 'current_liability', 'provider_payables'],
        ['2060', 'Provider Payouts in Transit', 'liability', 'current_liability', 'payouts_in_transit'],
        ['2100', 'Unearned Revenue (paid in advance)', 'liability', 'current_liability', null],
        ['2200', 'VAT Output', 'liability', 'vat_output', 'vat_output'],
        ['2210', 'VAT Payable to SARS', 'liability', 'current_liability', 'vat_payable'],
        ['2300', 'PAYE Payable', 'liability', 'current_liability', 'paye_payable'],
        ['2310', 'UIF Payable', 'liability', 'current_liability', 'uif_payable'],
        ['2320', 'SDL Payable', 'liability', 'current_liability', 'sdl_payable'],
        ['2330', 'Net Salaries Payable', 'liability', 'current_liability', 'salaries_payable'],
        ['2340', 'Retirement Fund & Other Deductions Payable', 'liability', 'current_liability', 'payroll_deductions'],
        ['2350', 'Medical Aid Payable', 'liability', 'current_liability', 'medical_payable'],
        ['2360', 'Pension & Provident Funds Payable', 'liability', 'current_liability', 'retirement_payable'],
        ['2370', 'Employee Expense Claims Payable', 'liability', 'current_liability', 'claims_payable'],
        ['2400', 'Accrued Expenses', 'liability', 'current_liability', null],
        ['2500', 'Credit Card', 'liability', 'current_liability', null],
        ['2700', 'Long-term Loan', 'liability', 'long_term_liability', null],
        ['2800', "Directors' / Shareholders' Loans", 'liability', 'long_term_liability', null],
        ['2900', 'Suspense (to review)', 'liability', 'current_liability', 'suspense'],

        // Equity
        ['3000', 'Share Capital', 'equity', 'equity', null],
        ['3100', 'Retained Earnings', 'equity', 'retained_earnings', 'retained_earnings'],
        ['3200', 'Dividends Declared', 'equity', 'equity', null],
        ['3900', 'Opening Balance Equity', 'equity', 'equity', 'opening_balance'],

        // Income — platform revenue by service (posted automatically from the marketplace)
        ['4000', 'Commission — Doctor Consults', 'income', 'revenue', 'commission_consult'],
        ['4010', 'Commission — Appointments', 'income', 'revenue', 'commission_appointment'],
        ['4020', 'Commission — Shuttle Rides', 'income', 'revenue', 'commission_shuttle'],
        ['4030', 'Commission — Pharmacy Orders', 'income', 'revenue', 'commission_pharmacy'],
        ['4040', 'Commission — Labs, Radiology & Partners', 'income', 'revenue', 'commission_lab'],
        ['4050', 'Commission — Other', 'income', 'revenue', 'commission_other'],
        ['4100', 'Patient Service Fees', 'income', 'revenue', 'patient_fees'],
        ['4200', 'Patient Subscriptions', 'income', 'revenue', 'subscription_income'],
        ['4210', 'Practice Software Subscriptions', 'income', 'revenue', 'practice_subscription_income'],
        ['4300', 'Direct Service Revenue (no provider)', 'income', 'revenue', 'direct_revenue'],
        ['4400', 'Advertising & Sponsorship Income', 'income', 'revenue', null],
        ['4500', 'Corporate & Wellness Contracts', 'income', 'revenue', null],
        ['4800', 'Interest Received', 'income', 'other_income', null],
        ['4850', 'Profit / (Loss) on Disposal of Assets', 'income', 'other_income', 'asset_disposal'],
        ['4860', 'Employment Tax Incentive (ETI)', 'income', 'other_income', 'eti_income'],
        ['4900', 'Sundry Income', 'income', 'other_income', null],
        ['4950', 'Platform Adjustments', 'income', 'other_income', 'platform_adjustments'],

        // Cost of sales — the cost of running the marketplace
        ['5000', 'Payment Gateway Fees', 'expense', 'cost_of_sales', 'gateway_fees'],
        ['5010', 'SMS, WhatsApp & Messaging', 'expense', 'cost_of_sales', null],
        ['5020', 'Video & Calling Services', 'expense', 'cost_of_sales', null],
        ['5030', 'Maps & Location Services', 'expense', 'cost_of_sales', null],
        ['5040', 'Cloud Hosting & Servers', 'expense', 'cost_of_sales', null],
        ['5050', 'Promotions & Promo Codes', 'expense', 'cost_of_sales', null],
        ['5060', 'Provider Adjustments & Goodwill', 'expense', 'cost_of_sales', 'provider_adjustments'],
        ['5070', 'Sales Rep Commissions', 'expense', 'cost_of_sales', 'sales_commission'],

        // Operating expenses
        ['6000', 'Advertising & Marketing', 'expense', 'operating_expense', null],
        ['6010', 'Bank Charges', 'expense', 'operating_expense', 'bank_charges'],
        ['6020', 'Salaries & Wages', 'expense', 'operating_expense', 'salaries'],
        ['6025', 'Employer UIF & SDL', 'expense', 'operating_expense', 'employer_contributions'],
        ['6027', 'Retirement Fund Contributions (employer)', 'expense', 'operating_expense', 'employer_retirement'],
        ['6028', 'Medical Aid Contributions (employer)', 'expense', 'operating_expense', 'employer_medical'],
        ['6030', 'Rent & Office Costs', 'expense', 'operating_expense', null],
        ['6040', 'Telephone & Internet', 'expense', 'operating_expense', null],
        ['6050', 'Electricity & Water', 'expense', 'operating_expense', null],
        ['6060', 'Fuel & Travel', 'expense', 'operating_expense', null],
        ['6065', 'Accommodation', 'expense', 'operating_expense', null],
        ['6070', 'Insurance (incl. professional indemnity)', 'expense', 'operating_expense', null],
        ['6080', 'Regulatory & Compliance (HPCSA, SAPC, Information Regulator)', 'expense', 'operating_expense', null],
        ['6085', 'Annual Returns (CIPC)', 'expense', 'operating_expense', null],
        ['6090', 'Accounting, Audit & Legal Fees', 'expense', 'operating_expense', null],
        ['6100', 'Office Supplies & Stationery', 'expense', 'operating_expense', null],
        ['6110', 'Software & Subscriptions', 'expense', 'operating_expense', null],
        ['6120', 'Repairs & Maintenance', 'expense', 'operating_expense', null],
        ['6130', 'Training & Development', 'expense', 'operating_expense', null],
        ['6140', 'Depreciation & Amortisation', 'expense', 'operating_expense', 'depreciation'],
        ['6150', 'Entertainment', 'expense', 'operating_expense', null],
        ['6160', 'Vehicle Running Costs (shuttle fleet)', 'expense', 'operating_expense', null],
        ['6170', 'Medical Supplies & PPE', 'expense', 'operating_expense', null],
        ['6180', 'Bad Debts', 'expense', 'operating_expense', 'bad_debts'],
        ['6900', 'Sundry Expenses', 'expense', 'operating_expense', null],
        ['7000', 'Interest Paid', 'expense', 'other_expense', null],
        ['8000', 'Income Tax', 'expense', 'other_expense', null],
    ];

    /** Fill in whatever is missing: tax rates, accounts, SARS tables, settings. Never changes existing rows. */
    public static function ensure(): void
    {
        if (! Schema::hasTable('acc_accounts')) {
            return;
        }
        foreach ([['Standard rate (15%)', 'STD', 15, false], ['Zero-rated (0%)', 'ZERO', 0, false], ['Exempt', 'EXEMPT', 0, false], ['No VAT', 'NONE', 0, true]] as [$name, $code, $rate, $default]) {
            TaxRate::query()->firstOrCreate(['code' => $code], ['name' => $name, 'rate' => $rate, 'is_default' => $default]);
        }

        foreach (self::ACCOUNTS as [$code, $name, $type, $subtype, $key]) {
            if ($key && Account::query()->where('system_key', $key)->exists()) {
                continue;
            }
            if ($existing = Account::query()->where('code', $code)->first()) {
                // Older installs: an account that later became a system account gets its key (never overwrites one).
                if ($key && ! $existing->system_key) {
                    $existing->update(['system_key' => $key]);
                }

                continue;
            }
            Account::query()->create(['code' => $code, 'name' => $name, 'type' => $type, 'subtype' => $subtype, 'system_key' => $key]);
        }

        self::taxTables();
        \App\Services\Payroll\PayItemCatalogue::ensure();
        \App\Services\Hr\LeaveTypeCatalogue::ensure();

        $settings = AccountingSetting::current();
        if (! $settings->default_bank_account_id) {
            $settings->update(['default_bank_account_id' => Account::systemId('bank_main')]);
        }
        if (! $settings->platform_posting_from) {
            // Marketplace activity is brought in from the start of the current financial year (changeable in settings).
            $settings->update(['platform_posting_from' => $settings->yearStart(now())->toDateString()]);
        }
    }

    /** SARS tables. Add each new year from the Budget tables under Accounting → Payroll → Tax tables. */
    protected static function taxTables(): void
    {
        PayrollTaxTable::query()->firstOrCreate(['label' => '2025/26'], [
            'starts_on' => '2025-03-01', 'ends_on' => '2026-02-28',
            'brackets' => [
                ['from' => 0, 'rate' => 18, 'base' => 0], ['from' => 237100, 'rate' => 26, 'base' => 42678],
                ['from' => 370500, 'rate' => 31, 'base' => 77362], ['from' => 512800, 'rate' => 36, 'base' => 121475],
                ['from' => 673000, 'rate' => 39, 'base' => 179147], ['from' => 857900, 'rate' => 41, 'base' => 251258],
                ['from' => 1817000, 'rate' => 45, 'base' => 644489],
            ],
            'rebate_primary' => 17235, 'rebate_secondary' => 9444, 'rebate_tertiary' => 3145,
            'medical_credit_main' => 364, 'medical_credit_additional' => 246,
            'uif_rate' => 1, 'uif_monthly_ceiling' => 17712, 'sdl_rate' => 1, 'sdl_annual_threshold' => 500000,
            'retirement_cap_percent' => 27.5, 'retirement_cap_annual' => 350000,
            'source_note' => 'SARS rates of tax for individuals, 2025/26 tax year. Verify against sars.gov.za before use.',
        ]);

        PayrollTaxTable::query()->firstOrCreate(['label' => '2026/27'], [
            'starts_on' => '2026-03-01', 'ends_on' => '2027-02-28',
            'brackets' => [
                ['from' => 0, 'rate' => 18, 'base' => 0], ['from' => 245100, 'rate' => 26, 'base' => 44118],
                ['from' => 383100, 'rate' => 31, 'base' => 79998], ['from' => 530200, 'rate' => 36, 'base' => 125599],
                ['from' => 695800, 'rate' => 39, 'base' => 185215], ['from' => 887000, 'rate' => 41, 'base' => 259783],
                ['from' => 1878600, 'rate' => 45, 'base' => 666339],
            ],
            'rebate_primary' => 17820, 'rebate_secondary' => 9765, 'rebate_tertiary' => 3249,
            'medical_credit_main' => 376, 'medical_credit_additional' => 254,
            'uif_rate' => 1, 'uif_monthly_ceiling' => 17712, 'sdl_rate' => 1, 'sdl_annual_threshold' => 500000,
            'retirement_cap_percent' => 27.5, 'retirement_cap_annual' => 350000,
            'source_note' => 'SARS rates of tax for individuals and medical tax credit rates, 2027 tax year (1 Mar 2026 – 28 Feb 2027). UIF ceiling, SDL and retirement cap carried over from 2025/26 — confirm if they change.',
        ]);

        // Payroll release A fields: fill only what is still empty, so admins' edits are never overwritten.
        if (Schema::hasColumn('acc_payroll_tax_tables', 'eti_bands')) {
            foreach (PayrollTaxTable::query()->get() as $t) {
                $t->update(array_filter([
                    'eti_bands' => $t->eti_bands ?: PayrollTaxTable::DEFAULT_ETI_BANDS,
                    'minimum_wage_hourly' => $t->minimum_wage_hourly ?: 28.79,
                ], fn ($v) => $v !== null));
            }
        }
    }
}
