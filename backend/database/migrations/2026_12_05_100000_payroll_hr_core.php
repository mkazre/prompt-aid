<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll & HR — release A: HR records (departments, positions, full employee profile, dependants, documents,
 * salary history), configurable pay items, staff loans, weekly / fortnightly / monthly payroll with payslip lines,
 * once-off inputs, ETI, terminations and the statutory settings (PAYE / UIF / SDL / COIDA references).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hr_departments')) {
            Schema::create('hr_departments', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('code', 20)->nullable();
                $table->foreignId('parent_id')->nullable()->constrained('hr_departments')->nullOnDelete();
                $table->foreignId('cost_centre_id')->nullable()->constrained('acc_cost_centres')->nullOnDelete();
                $table->unsignedBigInteger('manager_employee_id')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_positions')) {
            Schema::create('hr_positions', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->foreignId('department_id')->nullable()->constrained('hr_departments')->nullOnDelete();
                $table->foreignId('reports_to_id')->nullable()->constrained('hr_positions')->nullOnDelete();
                // Employment Equity occupational level (EEA2 / EEA4 / WSP)
                $table->string('occupational_level', 30)->nullable();
                $table->string('ofo_code', 20)->nullable(); // Organising Framework for Occupations (WSP)
                $table->string('grade', 20)->nullable();
                $table->decimal('salary_min', 14, 2)->nullable();
                $table->decimal('salary_max', 14, 2)->nullable();
                $table->unsignedSmallInteger('headcount')->default(1);
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::table('acc_employees', function (Blueprint $table) {
            $add = fn (string $col) => ! Schema::hasColumn('acc_employees', $col);
            // Personal
            if ($add('first_name')) {
                $table->string('title', 10)->nullable();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('initials', 10)->nullable();
                $table->string('preferred_name')->nullable();
                $table->string('gender', 10)->nullable(); // male | female | other
                $table->string('race', 10)->nullable(); // african | coloured | indian | white | other (EEA)
                $table->boolean('has_disability')->default(false);
                $table->string('disability_note')->nullable();
                $table->string('nationality', 60)->nullable();
                $table->string('citizenship', 20)->default('sa_citizen'); // sa_citizen | permanent_resident | foreign_national
                $table->string('id_type', 20)->default('sa_id'); // sa_id | passport | asylum
                $table->text('passport_number')->nullable();
                $table->string('passport_country', 3)->nullable();
                $table->date('work_permit_expiry')->nullable();
                $table->string('marital_status', 20)->nullable();
                $table->string('home_language', 40)->nullable();
                $table->string('personal_email')->nullable();
                $table->string('alt_phone', 40)->nullable();
                $table->text('residential_address')->nullable();
                $table->string('residential_postal_code', 10)->nullable();
                $table->text('postal_address')->nullable();
                $table->string('emergency_name')->nullable();
                $table->string('emergency_relationship', 60)->nullable();
                $table->string('emergency_phone', 40)->nullable();
                // Employment
                $table->foreignId('department_id')->nullable()->constrained('hr_departments')->nullOnDelete();
                $table->foreignId('position_id')->nullable()->constrained('hr_positions')->nullOnDelete();
                $table->foreignId('manager_id')->nullable()->constrained('acc_employees')->nullOnDelete();
                $table->foreignId('cost_centre_id')->nullable()->constrained('acc_cost_centres')->nullOnDelete();
                $table->string('employment_type', 20)->default('permanent'); // permanent | fixed_term | part_time | temporary | casual | contractor
                $table->date('group_join_date')->nullable(); // for ETI and service years when re-employed
                $table->date('probation_end')->nullable();
                $table->date('contract_end')->nullable();
                $table->unsignedSmallInteger('notice_period_days')->nullable();
                $table->string('work_location')->nullable();
                $table->string('professional_body', 60)->nullable(); // HPCSA, SANC, SAPC…
                $table->string('professional_number', 40)->nullable();
                $table->date('professional_expiry')->nullable();
                // Pay
                $table->string('pay_frequency', 12)->default('monthly'); // monthly | fortnightly | weekly
                $table->string('pay_basis', 10)->default('salary'); // salary | hourly | daily
                $table->decimal('hourly_rate', 12, 2)->nullable();
                $table->decimal('daily_rate', 12, 2)->nullable();
                $table->decimal('hours_per_day', 5, 2)->default(8);
                $table->decimal('days_per_week', 3, 1)->default(5);
                $table->string('payment_method', 10)->default('eft'); // eft | cash | cheque
                $table->string('bank_account_type', 20)->nullable(); // cheque | savings | transmission
                $table->string('bank_account_holder')->nullable();
                $table->string('bank_relationship', 10)->default('own'); // own | joint | third_party
                // Tax & statutory
                $table->string('tax_status', 20)->default('normal'); // normal | directive | non_standard
                $table->decimal('tax_directive_percent', 5, 2)->nullable();
                $table->string('tax_directive_number', 40)->nullable();
                $table->boolean('eti_excluded')->default(false); // connected person, domestic worker, etc.
                $table->boolean('sdl_exempt')->default(false);
                $table->string('uif_exempt_reason', 60)->nullable();
                // Termination
                $table->string('termination_reason', 4)->nullable(); // UIF / SARS reason code
                $table->string('termination_note')->nullable();
            }
        });

        if (! Schema::hasTable('hr_dependants')) {
            Schema::create('hr_dependants', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->string('name');
                $table->string('relationship', 30); // spouse | child | parent | other
                $table->date('date_of_birth')->nullable();
                $table->text('id_number')->nullable();
                $table->boolean('on_medical_aid')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_documents')) {
            Schema::create('hr_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->string('category', 30); // contract | id | qualification | permit | registration | warning | medical | other
                $table->string('title');
                $table->string('path');
                $table->string('original_name')->nullable();
                $table->date('expires_on')->nullable()->index();
                $table->text('notes')->nullable();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_salary_history')) {
            Schema::create('hr_salary_history', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->date('effective_date');
                $table->string('pay_basis', 10)->default('salary');
                $table->decimal('old_amount', 14, 2)->nullable();
                $table->decimal('new_amount', 14, 2);
                $table->string('reason', 60)->nullable(); // annual increase | promotion | adjustment | starting salary
                $table->string('notes')->nullable();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('acc_pay_items')) {
            Schema::create('acc_pay_items', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name');
                // earning | allowance | fringe_benefit | deduction | company_contribution
                $table->string('category', 24);
                // fixed | hours_x_rate | days_x_rate | percent_of_basic | percent_of_value
                $table->string('calc_type', 20)->default('fixed');
                $table->decimal('multiplier', 6, 3)->default(1);    // e.g. overtime 1.5
                $table->decimal('default_percent', 7, 3)->nullable(); // e.g. pension 7.5% of basic, car 3.5% of value
                $table->decimal('taxable_percent', 5, 2)->default(100); // travel allowance 80, non-taxable 0
                $table->boolean('is_irregular')->default(false); // bonus / annual payment: taxed with SARS's annual-payment method
                $table->boolean('uif_applies')->default(true);
                $table->boolean('sdl_applies')->default(true);
                $table->boolean('coida_applies')->default(true);
                // Deduction / contribution tax treatment
                // none | pension | provident | retirement_annuity | medical | union | garnishee | loan | advance | income_protection | other
                $table->string('deduction_type', 24)->nullable();
                $table->string('irp5_code', 4)->nullable();        // SARS source code on the IRP5
                $table->string('fringe_irp5_code', 4)->nullable(); // for company contributions: the taxable fringe benefit code
                $table->foreignId('expense_account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
                $table->foreignId('liability_account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
                $table->boolean('is_system')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort')->default(100);
                $table->string('description')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_loans')) {
            Schema::create('hr_loans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->string('kind', 10)->default('loan'); // loan | advance
                $table->string('description')->nullable();
                $table->date('issued_on');
                $table->decimal('principal', 14, 2);
                $table->decimal('instalment', 14, 2);
                $table->decimal('interest_rate', 6, 3)->default(0); // % per year charged to the employee
                $table->date('first_deduction_on')->nullable();
                $table->string('status', 10)->default('active'); // active | settled | written_off
                $table->foreignId('journal_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('acc_employee_pay_items')) {
            Schema::create('acc_employee_pay_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->foreignId('pay_item_id')->constrained('acc_pay_items')->cascadeOnDelete();
                $table->decimal('amount', 14, 2)->nullable();     // fixed amount per pay period
                $table->decimal('quantity', 10, 2)->nullable();   // hours / days for rate items
                $table->decimal('percent', 7, 3)->nullable();     // overrides the item's default percent
                $table->decimal('basis_value', 14, 2)->nullable(); // e.g. company car determined value
                $table->date('starts_on')->nullable();
                $table->date('ends_on')->nullable();
                $table->string('reference')->nullable(); // policy / case / membership number
                $table->string('notes')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('acc_payroll_runs', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_payroll_runs', 'frequency')) {
                $table->string('frequency', 12)->default('monthly');
                $table->date('period_start')->nullable();
                $table->date('period_end')->nullable();
                $table->string('tax_year', 10)->nullable();
                $table->decimal('total_employer', 14, 2)->default(0); // company contributions (excl. UIF/SDL)
                $table->decimal('total_eti', 14, 2)->default(0);
                $table->decimal('total_deductions', 14, 2)->default(0);
                $table->string('notes', 500)->nullable();
                $table->timestamp('salaries_paid_at')->nullable();
                $table->foreignId('payment_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
            }
        });
        // A period key per frequency: "2026-12" (monthly), "W2026-12-07" (weekly), "F2026-12-07" (fortnightly).
        $this->dropPeriodUnique();
        Schema::table('acc_payroll_runs', function (Blueprint $table) {
            $table->string('period', 20)->change();
        });
        Schema::table('acc_payroll_runs', function (Blueprint $table) {
            $table->unique(['frequency', 'period'], 'acc_payroll_runs_freq_period_unique');
        });

        Schema::table('acc_payslips', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_payslips', 'taxable_income')) {
                $table->decimal('cash_earnings', 14, 2)->default(0);
                $table->decimal('fringe_benefits', 14, 2)->default(0);
                $table->decimal('taxable_income', 14, 2)->default(0);
                $table->decimal('total_deductions', 14, 2)->default(0);
                $table->decimal('employer_contributions', 14, 2)->default(0);
                $table->decimal('eti', 14, 2)->default(0);
                $table->decimal('uif_remuneration', 14, 2)->default(0);
                $table->decimal('sdl_remuneration', 14, 2)->default(0);
                $table->decimal('hours_worked', 8, 2)->nullable();
                $table->decimal('days_worked', 6, 2)->nullable();
                $table->boolean('is_final')->default(false); // termination payslip
                $table->foreignId('cost_centre_id')->nullable()->constrained('acc_cost_centres')->nullOnDelete();
                $table->foreignId('department_id')->nullable()->constrained('hr_departments')->nullOnDelete();
                $table->json('ytd')->nullable();
                $table->json('warnings')->nullable();
                $table->timestamp('emailed_at')->nullable();
            }
        });

        if (! Schema::hasTable('acc_payslip_lines')) {
            Schema::create('acc_payslip_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('payslip_id')->constrained('acc_payslips')->cascadeOnDelete();
                $table->foreignId('pay_item_id')->nullable()->constrained('acc_pay_items')->nullOnDelete();
                $table->foreignId('loan_id')->nullable()->constrained('hr_loans')->nullOnDelete();
                $table->string('category', 24); // earning | allowance | fringe_benefit | deduction | company_contribution | statutory
                $table->string('code', 20)->nullable();
                $table->string('name');
                $table->decimal('quantity', 10, 2)->nullable();
                $table->decimal('rate', 14, 4)->nullable();
                $table->decimal('amount', 14, 2);
                $table->decimal('taxable_amount', 14, 2)->default(0);
                $table->string('irp5_code', 4)->nullable();
                $table->boolean('is_irregular')->default(false);
                $table->unsignedSmallInteger('sort')->default(100);
            });
        }

        if (! Schema::hasTable('acc_payroll_inputs')) {
            Schema::create('acc_payroll_inputs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->foreignId('payroll_run_id')->nullable()->constrained('acc_payroll_runs')->nullOnDelete();
                $table->foreignId('pay_item_id')->nullable()->constrained('acc_pay_items')->cascadeOnDelete();
                // item | hours | days | leave_payout | tax_override  (hours / days override the normal hours of hourly / daily staff)
                $table->string('kind', 16)->default('item');
                $table->date('effective_date'); // picked up by the first run whose period ends on/after this date
                $table->decimal('quantity', 10, 2)->nullable();
                $table->decimal('amount', 14, 2)->nullable();
                $table->decimal('tax_amount', 14, 2)->nullable(); // tax per SARS directive (lump sums)
                $table->string('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        Schema::table('acc_payroll_tax_tables', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_payroll_tax_tables', 'official_interest_rate')) {
                $table->decimal('official_interest_rate', 6, 3)->default(8.25); // repo + 1% (low-interest loan fringe benefit)
                $table->decimal('coida_earnings_ceiling', 14, 2)->nullable();
                $table->decimal('minimum_wage_hourly', 8, 2)->nullable();
                $table->json('eti_bands')->nullable();
            }
        });

        Schema::table('acc_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_settings', 'paye_reference')) {
                $table->string('paye_reference', 20)->nullable(); // 7xxxxxxxxx
                $table->string('sdl_reference', 20)->nullable();  // Lxxxxxxxxx
                $table->string('uif_reference', 20)->nullable();  // Uxxxxxxxxx
                $table->string('uif_employer_number', 20)->nullable(); // Department of Labour reference
                $table->string('coida_reference', 30)->nullable();
                $table->string('sic_code', 10)->nullable();
                $table->string('seta', 40)->nullable();
                $table->string('payroll_contact_name')->nullable();
                $table->string('payroll_contact_phone', 40)->nullable();
                $table->string('payroll_contact_email')->nullable();
                $table->boolean('eti_enabled')->default(true);
                $table->boolean('sdl_registered')->default(true);
                $table->boolean('payslip_password')->default(true); // emailed payslip PDFs are opened with the ID / passport number
                $table->string('payslip_message', 1000)->nullable();
                $table->unsignedTinyInteger('monthly_pay_day')->default(25);
            }
        });

        $this->backfill();
    }

    private function dropPeriodUnique(): void
    {
        try {
            Schema::table('acc_payroll_runs', fn (Blueprint $table) => $table->dropUnique('acc_payroll_runs_period_unique'));
        } catch (\Throwable) {
            // already gone
        }
    }

    /** Existing data → the new structure: names split, period dates, the default pay items, and old flat amounts as pay items. */
    private function backfill(): void
    {
        foreach (DB::table('acc_employees')->whereNull('first_name')->get(['id', 'name', 'basic_salary', 'start_date']) as $e) {
            $parts = preg_split('/\s+/', trim((string) $e->name)) ?: [];
            $last = count($parts) > 1 ? array_pop($parts) : null;
            DB::table('acc_employees')->where('id', $e->id)->update([
                'first_name' => implode(' ', $parts) ?: $e->name, 'last_name' => $last,
                'initials' => implode('', array_map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)), $parts)) ?: null,
            ]);
            if ((float) $e->basic_salary > 0 && ! DB::table('hr_salary_history')->where('employee_id', $e->id)->exists()) {
                DB::table('hr_salary_history')->insert(['employee_id' => $e->id, 'effective_date' => $e->start_date ?? now()->toDateString(),
                    'new_amount' => $e->basic_salary, 'reason' => 'Starting salary', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        foreach (DB::table('acc_payroll_runs')->whereNull('period_start')->get(['id', 'period']) as $r) {
            if (preg_match('/^\d{4}-\d{2}$/', $r->period)) {
                $s = \Carbon\Carbon::parse($r->period.'-01');
                DB::table('acc_payroll_runs')->where('id', $r->id)->update(['frequency' => 'monthly',
                    'period_start' => $s->toDateString(), 'period_end' => $s->copy()->endOfMonth()->toDateString()]);
            }
        }

        \App\Services\Accounting\ChartOfAccounts::ensure(); // new payroll accounts, then the standard pay items

        // Old flat fields → recurring pay items (once only).
        $map = ['taxable_allowances' => 'ALLOW', 'retirement_contribution' => 'PENSION', 'other_deductions' => 'DEDUCT'];
        foreach (DB::table('acc_employees')->get() as $e) {
            foreach ($map as $col => $code) {
                $amount = (float) ($e->{$col} ?? 0);
                $item = DB::table('acc_pay_items')->where('code', $code)->value('id');
                if ($amount > 0 && $item && ! DB::table('acc_employee_pay_items')->where('employee_id', $e->id)->where('pay_item_id', $item)->exists()) {
                    DB::table('acc_employee_pay_items')->insert(['employee_id' => $e->id, 'pay_item_id' => $item, 'amount' => $amount,
                        'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
        DB::table('acc_employees')->update(['taxable_allowances' => 0, 'retirement_contribution' => 0, 'other_deductions' => 0]);
    }

    public function down(): void
    {
        // Additive only — rolling back would destroy payroll history.
    }
};
