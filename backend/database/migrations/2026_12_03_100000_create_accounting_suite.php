<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prompt Aid's own books: double-entry general ledger, invoices (AR), bills (AP), bank & reconciliation, VAT,
 * budgets, recurring documents and SA payroll. Adapted from the Morena "sales books" engine.
 *
 * Every table is prefixed acc_ so it never collides with the marketplace tables (invoices, payments, ledger_entries…).
 * The marketplace sub-ledger (ledger_entries: what each provider is owed) is summarised into these books by
 * App\Services\Accounting\PlatformBridge; ledger_entries.gl_journal_id marks lines already posted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('type', 20);    // asset | liability | equity | income | expense
            $table->string('subtype', 30); // drives report grouping + cash-flow classification (see Account::SUBTYPES)
            $table->string('system_key', 40)->nullable()->unique(); // accounts automatic postings depend on
            $table->string('description')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('acc_tax_rates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 20)->unique(); // STD, ZERO, EXEMPT, NONE
            $table->decimal('rate', 5, 2);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('acc_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10)->default('customer'); // customer | supplier | both
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('vat_number', 30)->nullable();
            $table->string('registration_number', 40)->nullable();
            $table->text('address')->nullable();
            // Marketplace link: the provider this contact stands for in the books (doctor/clinic/driver/pharmacy/partner),
            // or a user (future CRM / sales customers). Both optional.
            $table->string('party_type', 20)->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['party_type', 'party_id']);
        });

        Schema::create('acc_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique();
            $table->date('date')->index();
            $table->string('reference')->nullable();
            $table->string('memo')->nullable();
            $table->string('source_type')->nullable(); // Invoice, Bill, Payment, PayrollRun, Payout, platform…
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_event', 40)->nullable(); // automatic postings: one journal per (source, event)
            $table->string('status', 10)->default('posted'); // posted | void
            $table->foreignId('reverses_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['source_type', 'source_id']);
            $table->unique(['source_type', 'source_id', 'source_event'], 'acc_je_source_event');
        });

        Schema::create('acc_journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('acc_journal_entries')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('acc_contacts')->nullOnDelete();
            $table->foreignId('tax_rate_id')->nullable()->constrained('acc_tax_rates')->nullOnDelete();
            $table->string('description')->nullable();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->decimal('tax_base', 14, 2)->nullable(); // VAT lines: the net amount the VAT was charged on (VAT201)
            $table->index(['account_id', 'journal_entry_id']);
        });

        foreach (['invoice', 'bill'] as $kind) {
            Schema::create("acc_{$kind}s", function (Blueprint $table) {
                $table->id();
                $table->string('number', 30)->nullable()->unique();
                $table->foreignId('contact_id')->constrained('acc_contacts')->restrictOnDelete();
                $table->date('date');
                $table->date('due_date');
                $table->string('reference')->nullable(); // customer order no. / supplier invoice no.
                $table->string('status', 10)->default('draft'); // draft | approved | partial | paid | void
                $table->decimal('subtotal', 14, 2)->default(0);
                $table->decimal('vat_total', 14, 2)->default(0);
                $table->decimal('total', 14, 2)->default(0);
                $table->decimal('amount_paid', 14, 2)->default(0);
                $table->text('notes')->nullable();
                // Future Sales / CRM modules link their records here (e.g. a corporate deal or sales order).
                $table->string('origin_type')->nullable();
                $table->unsignedBigInteger('origin_id')->nullable();
                $table->foreignId('journal_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['status', 'due_date']);
            });

            Schema::create("acc_{$kind}_lines", function (Blueprint $table) use ($kind) {
                $table->id();
                $table->foreignId("{$kind}_id")->constrained("acc_{$kind}s")->cascadeOnDelete();
                $table->foreignId('account_id')->constrained('acc_accounts')->restrictOnDelete();
                $table->foreignId('tax_rate_id')->nullable()->constrained('acc_tax_rates')->nullOnDelete();
                $table->foreignId('contact_id')->nullable()->constrained('acc_contacts')->nullOnDelete();
                $table->string('description');
                $table->decimal('quantity', 12, 2)->default(1);
                $table->decimal('unit_price', 14, 2);
                $table->decimal('line_total', 14, 2); // excl. VAT
                $table->decimal('vat_amount', 14, 2)->default(0);
                $table->unsignedSmallInteger('position')->default(0);
            });
        }

        Schema::create('acc_payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique();
            $table->string('direction', 10); // received | made
            $table->foreignId('contact_id')->nullable()->constrained('acc_contacts')->nullOnDelete();
            $table->foreignId('bank_account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->date('date');
            $table->decimal('amount', 14, 2);
            $table->string('method', 30)->default('eft');
            $table->string('reference')->nullable();
            $table->string('status', 10)->default('posted'); // posted | void
            $table->string('receipt_path')->nullable(); // attached slip / proof of payment (private disk)
            $table->foreignId('journal_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('acc_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('acc_payments')->cascadeOnDelete();
            $table->string('document_type'); // Invoice | Bill
            $table->unsignedBigInteger('document_id');
            $table->decimal('amount', 14, 2);
            $table->index(['document_type', 'document_id']);
        });

        Schema::create('acc_bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('acc_accounts')->cascadeOnDelete();
            $table->date('statement_date');
            $table->decimal('statement_balance', 14, 2);
            $table->decimal('ledger_balance', 14, 2);
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('acc_bank_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('acc_accounts')->cascadeOnDelete();
            $table->date('date')->index();
            $table->string('description');
            $table->string('reference')->nullable();
            $table->decimal('amount', 14, 2); // + money in, − money out (as on the statement)
            $table->string('status', 12)->default('unmatched'); // unmatched | matched | reconciled | ignored
            $table->foreignId('journal_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
            $table->foreignId('reconciliation_id')->nullable()->constrained('acc_bank_reconciliations')->nullOnDelete();
            $table->string('import_hash', 64)->nullable()->unique(); // de-duplicates re-imported statements
            $table->timestamps();
        });

        // Singleton (one row).
        Schema::create('acc_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('financial_year_start_month')->default(3); // SA norm: March–February
            $table->date('lock_date')->nullable(); // nothing on/before this date can be posted, edited or voided
            $table->string('invoice_prefix', 10)->default('INV-');
            $table->unsignedSmallInteger('invoice_due_days')->default(30);
            $table->string('invoice_footer', 500)->nullable(); // banking details etc. shown on invoices
            $table->foreignId('default_bank_account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
            $table->boolean('vat_registered')->default(false);
            $table->string('vat_number', 30)->nullable();
            // Marketplace → books.
            $table->boolean('platform_posting_enabled')->default(true);
            $table->date('platform_posting_from')->nullable(); // marketplace activity before this date is not brought in
            $table->timestamp('platform_last_run_at')->nullable();
            $table->string('platform_last_error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('acc_recurring_documents', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10); // invoice | bill
            $table->foreignId('contact_id')->constrained('acc_contacts')->cascadeOnDelete();
            $table->string('reference')->nullable();
            $table->json('lines'); // same shape as an invoice/bill save payload
            $table->string('frequency', 10)->default('monthly'); // monthly | quarterly | yearly
            $table->unsignedTinyInteger('day_of_month')->default(1);
            $table->unsignedSmallInteger('due_days')->default(30);
            $table->boolean('auto_approve')->default(true);
            $table->date('next_run_on')->index();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('acc_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('acc_accounts')->cascadeOnDelete();
            $table->string('period', 7); // YYYY-MM
            $table->decimal('amount', 14, 2);
            $table->timestamps();
            $table->unique(['account_id', 'period']);
        });

        // ---- payroll (SARS: PAYE annualised, UIF, SDL, EMP201) ----

        Schema::create('acc_payroll_tax_tables', function (Blueprint $table) {
            $table->id();
            $table->string('label', 20)->unique(); // "2026/27"
            $table->date('starts_on');
            $table->date('ends_on');
            $table->json('brackets'); // [{from, rate, base}] annual
            $table->decimal('rebate_primary', 10, 2);
            $table->decimal('rebate_secondary', 10, 2); // 65+
            $table->decimal('rebate_tertiary', 10, 2);  // 75+
            $table->decimal('medical_credit_main', 8, 2);       // monthly, main member + first dependant each
            $table->decimal('medical_credit_additional', 8, 2); // monthly, each further dependant
            $table->decimal('uif_rate', 5, 2)->default(1);
            $table->decimal('uif_monthly_ceiling', 10, 2);
            $table->decimal('sdl_rate', 5, 2)->default(1);
            $table->decimal('sdl_annual_threshold', 12, 2)->default(500000);
            $table->decimal('retirement_cap_percent', 5, 2)->default(27.5);
            $table->decimal('retirement_cap_annual', 12, 2)->default(350000);
            $table->string('source_note')->nullable();
            $table->timestamps();
        });

        // Prompt Aid has no HR module yet: employees live here (a later CRM/HR module can take them over via user_id).
        Schema::create('acc_employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_number', 20)->nullable()->unique();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('job_title')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // staff login, if any
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('basic_salary', 12, 2)->default(0);              // monthly
            $table->decimal('taxable_allowances', 12, 2)->default(0);        // monthly (travel, cellphone…)
            $table->decimal('retirement_contribution', 12, 2)->default(0);   // monthly employee pension/RA
            $table->unsignedTinyInteger('medical_aid_members')->default(0);  // incl. main member
            $table->decimal('other_deductions', 12, 2)->default(0);          // monthly, after tax
            $table->date('date_of_birth')->nullable();
            $table->text('tax_number')->nullable();          // encrypted at rest
            $table->text('id_number')->nullable();           // encrypted at rest
            $table->string('bank_name')->nullable();
            $table->text('bank_account_number')->nullable(); // encrypted at rest
            $table->string('bank_branch_code', 10)->nullable();
            $table->boolean('uif_exempt')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('acc_payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7)->unique(); // YYYY-MM
            $table->date('pay_date');
            $table->string('status', 10)->default('draft'); // draft | finalised
            $table->foreignId('tax_table_id')->constrained('acc_payroll_tax_tables')->restrictOnDelete();
            $table->decimal('total_gross', 14, 2)->default(0);
            $table->decimal('total_paye', 14, 2)->default(0);
            $table->decimal('total_uif', 14, 2)->default(0); // employee + employer
            $table->decimal('total_sdl', 14, 2)->default(0);
            $table->decimal('total_net', 14, 2)->default(0);
            $table->foreignId('journal_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
            $table->foreignId('finalised_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('acc_payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('acc_payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('acc_employees')->restrictOnDelete();
            $table->decimal('basic_salary', 12, 2);
            $table->decimal('allowances', 12, 2)->default(0);
            $table->decimal('gross', 12, 2);
            $table->decimal('retirement', 12, 2)->default(0);
            $table->decimal('paye', 12, 2);
            $table->decimal('uif_employee', 12, 2);
            $table->decimal('uif_employer', 12, 2);
            $table->decimal('sdl', 12, 2);
            $table->decimal('other_deductions', 12, 2)->default(0);
            $table->decimal('net', 12, 2);
            $table->json('workings'); // annualised income, tax before rebates, rebates, credits — shown on the payslip
            $table->unique(['payroll_run_id', 'employee_id']);
        });

        // Marketplace sub-ledger lines already summarised into the books.
        if (Schema::hasTable('ledger_entries') && ! Schema::hasColumn('ledger_entries', 'gl_journal_id')) {
            Schema::table('ledger_entries', function (Blueprint $table) {
                $table->unsignedBigInteger('gl_journal_id')->nullable()->index();
            });
        }

        // Chart of accounts, tax rates, SARS tables and settings (idempotent; safe on a live system).
        \App\Services\Accounting\ChartOfAccounts::ensure();
    }

    public function down(): void
    {
        if (Schema::hasColumn('ledger_entries', 'gl_journal_id')) {
            Schema::table('ledger_entries', function (Blueprint $table) {
                $table->dropIndex(['gl_journal_id']);
                $table->dropColumn('gl_journal_id');
            });
        }
        foreach (['acc_payslips', 'acc_payroll_runs', 'acc_employees', 'acc_payroll_tax_tables', 'acc_budgets', 'acc_recurring_documents',
            'acc_settings', 'acc_bank_transactions', 'acc_bank_reconciliations', 'acc_payment_allocations', 'acc_payments',
            'acc_bill_lines', 'acc_bills', 'acc_invoice_lines', 'acc_invoices', 'acc_journal_lines', 'acc_journal_entries',
            'acc_contacts', 'acc_tax_rates', 'acc_accounts'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
