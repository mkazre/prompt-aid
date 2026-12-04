<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll & HR release B: leave (types, requests, adjustments, public holidays), timesheets, expense claims,
 * employee self-service change requests, and the source link from payroll inputs back to what created them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hr_leave_types')) {
            Schema::create('hr_leave_types', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name');
                // accrual: monthly (days a year, earned monthly) | sick_cycle (BCEA 36-month cycle) | annual_grant (days each leave year) | none
                $table->string('accrual', 20)->default('none');
                $table->decimal('days_per_year', 6, 2)->default(0);       // for a 5-day week; scaled for other weeks
                $table->unsignedSmallInteger('cycle_months')->default(12);
                $table->decimal('max_carry_over', 6, 2)->nullable();      // null = no limit
                $table->unsignedSmallInteger('min_service_months')->default(0);
                $table->boolean('is_paid')->default(true);
                $table->boolean('allow_negative')->default(false);
                $table->boolean('allow_half_days')->default(true);
                $table->unsignedSmallInteger('note_required_after_days')->nullable(); // e.g. sick note after 2 days
                $table->boolean('payout_on_termination')->default(false);
                $table->string('color', 9)->nullable();
                $table->boolean('is_system')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->text('description')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_public_holidays')) {
            Schema::create('hr_public_holidays', function (Blueprint $table) {
                $table->id();
                $table->date('date')->unique();
                $table->string('name');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_leave_requests')) {
            Schema::create('hr_leave_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->foreignId('leave_type_id')->constrained('hr_leave_types')->restrictOnDelete();
                $table->date('start_date');
                $table->date('end_date');
                $table->boolean('half_day')->default(false);
                $table->decimal('days', 6, 2);
                $table->text('reason')->nullable();
                $table->string('attachment_path')->nullable();
                $table->string('attachment_name')->nullable();
                $table->string('status', 12)->default('pending'); // pending | approved | declined | cancelled
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('decision_note')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['employee_id', 'status']);
            });
        }

        if (! Schema::hasTable('hr_leave_adjustments')) {
            Schema::create('hr_leave_adjustments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->foreignId('leave_type_id')->constrained('hr_leave_types')->restrictOnDelete();
                $table->date('date');
                $table->decimal('days', 6, 2); // + adds to the balance, − takes off
                $table->string('kind', 12)->default('adjustment'); // opening | adjustment | payout
                $table->string('reason')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_timesheets')) {
            Schema::create('hr_timesheets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->date('week_start'); // Monday
                $table->string('status', 12)->default('draft'); // draft | submitted | approved | rejected
                $table->decimal('normal_hours', 7, 2)->default(0);
                $table->decimal('ot15_hours', 7, 2)->default(0);
                $table->decimal('ot20_hours', 7, 2)->default(0);
                $table->decimal('ph_hours', 7, 2)->default(0);
                $table->text('note')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('decision_note')->nullable();
                $table->timestamps();
                $table->unique(['employee_id', 'week_start']);
            });
        }

        if (! Schema::hasTable('hr_timesheet_entries')) {
            Schema::create('hr_timesheet_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('timesheet_id')->constrained('hr_timesheets')->cascadeOnDelete();
                $table->date('date');
                $table->decimal('normal_hours', 5, 2)->default(0);
                $table->decimal('ot15_hours', 5, 2)->default(0);
                $table->decimal('ot20_hours', 5, 2)->default(0);
                $table->decimal('ph_hours', 5, 2)->default(0);
                $table->string('note')->nullable();
                $table->timestamps();
                $table->unique(['timesheet_id', 'date']);
            });
        }

        if (! Schema::hasTable('hr_expense_claims')) {
            Schema::create('hr_expense_claims', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->string('reference', 20)->unique();
                $table->string('title');
                $table->string('status', 12)->default('draft'); // draft | submitted | approved | declined | paid
                $table->decimal('total', 12, 2)->default(0);
                $table->decimal('vat_total', 12, 2)->default(0);
                $table->string('payout', 10)->default('payroll'); // payroll | bank
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('decision_note')->nullable();
                $table->foreignId('journal_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
                $table->foreignId('payment_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
                $table->foreignId('payroll_input_id')->nullable()->constrained('acc_payroll_inputs')->nullOnDelete();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
                $table->index(['employee_id', 'status']);
            });
        }

        if (! Schema::hasTable('hr_expense_claim_lines')) {
            Schema::create('hr_expense_claim_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('claim_id')->constrained('hr_expense_claims')->cascadeOnDelete();
                $table->date('date');
                $table->string('category', 30);
                $table->string('description');
                $table->decimal('amount', 12, 2);     // incl. VAT
                $table->decimal('vat_amount', 12, 2)->default(0);
                $table->decimal('distance_km', 8, 1)->nullable(); // business travel in a private car
                $table->foreignId('account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
                $table->string('receipt_path')->nullable();
                $table->string('receipt_name')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_change_requests')) {
            Schema::create('hr_change_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->string('kind', 20)->default('banking');
                $table->text('changes'); // encrypted JSON (bank account numbers)
                $table->string('status', 12)->default('pending'); // pending | approved | declined
                $table->string('attachment_path')->nullable();
                $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('decision_note')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('acc_payroll_inputs', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_payroll_inputs', 'source_type')) {
                $table->string('source_type', 40)->nullable();      // timesheet | expense_claim | leave
                $table->unsignedBigInteger('source_id')->nullable();
                $table->index(['source_type', 'source_id']);
            }
        });

        Schema::table('acc_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_settings', 'mileage_rate')) {
                $table->decimal('mileage_rate', 6, 2)->default(4.84);   // SARS simplified rate per km
                $table->decimal('receipt_required_over', 10, 2)->default(0); // 0 = every line needs a slip
            }
        });

        \App\Services\Accounting\ChartOfAccounts::ensure();
    }

    public function down(): void
    {
        Schema::table('acc_settings', function (Blueprint $table) {
            if (Schema::hasColumn('acc_settings', 'mileage_rate')) {
                $table->dropColumn(['mileage_rate', 'receipt_required_over']);
            }
        });
        Schema::table('acc_payroll_inputs', function (Blueprint $table) {
            if (Schema::hasColumn('acc_payroll_inputs', 'source_type')) {
                $table->dropIndex(['source_type', 'source_id']);
                $table->dropColumn(['source_type', 'source_id']);
            }
        });
        foreach (['hr_change_requests', 'hr_expense_claim_lines', 'hr_expense_claims', 'hr_timesheet_entries', 'hr_timesheets',
            'hr_leave_adjustments', 'hr_leave_requests', 'hr_public_holidays', 'hr_leave_types'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
