<?php

use App\Services\Accounting\ChartOfAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounting, part 2: cost centres, quotes & purchase orders, customer & supplier credit notes (incl. bad-debt
 * write-offs and refunds), fixed asset register + depreciation, year-end close, emailing documents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_cost_centres', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach (['acc_journal_lines', 'acc_invoice_lines', 'acc_bill_lines'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->foreignId('cost_centre_id')->nullable()->constrained('acc_cost_centres')->nullOnDelete();
            });
        }
        foreach (['acc_invoices', 'acc_bills'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->decimal('amount_credited', 14, 2)->default(0); // credit notes / write-offs applied
                $table->timestamp('emailed_at')->nullable();
            });
        }

        // Quotes (to customers) and purchase orders (to suppliers): no effect on the books until converted.
        Schema::create('acc_estimates', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20); // quote | purchase_order
            $table->string('number', 30)->nullable()->unique();
            $table->foreignId('contact_id')->constrained('acc_contacts')->restrictOnDelete();
            $table->date('date');
            $table->date('expiry_date')->nullable(); // quote: valid until; PO: delivery date
            $table->string('reference')->nullable();
            $table->string('title')->nullable();
            $table->string('status', 15)->default('draft'); // draft | sent | accepted | declined | converted | void
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->string('converted_type')->nullable();
            $table->unsignedBigInteger('converted_id')->nullable();
            $table->string('origin_type')->nullable(); // Sales / CRM: the deal or opportunity this came from
            $table->unsignedBigInteger('origin_id')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['kind', 'status']);
        });

        // Customer credit notes (reduce what a customer owes) and supplier credit notes (reduce what we owe).
        Schema::create('acc_credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10); // customer | supplier
            $table->string('number', 30)->nullable()->unique();
            $table->foreignId('contact_id')->constrained('acc_contacts')->restrictOnDelete();
            $table->date('date');
            $table->string('reference')->nullable();
            $table->string('reason')->nullable();
            $table->string('status', 10)->default('draft'); // draft | open | applied | void
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('amount_used', 14, 2)->default(0); // applied to documents + refunded
            $table->boolean('is_write_off')->default(false);
            $table->text('notes')->nullable();
            $table->string('origin_type')->nullable();
            $table->unsignedBigInteger('origin_id')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
            $table->timestamp('emailed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['kind', 'status']);
        });

        foreach (['acc_estimate_lines' => ['estimate_id', 'acc_estimates'], 'acc_credit_note_lines' => ['credit_note_id', 'acc_credit_notes']] as $t => [$fk, $parent]) {
            Schema::create($t, function (Blueprint $table) use ($fk, $parent) {
                $table->id();
                $table->foreignId($fk)->constrained($parent)->cascadeOnDelete();
                $table->foreignId('account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
                $table->foreignId('tax_rate_id')->nullable()->constrained('acc_tax_rates')->nullOnDelete();
                $table->foreignId('cost_centre_id')->nullable()->constrained('acc_cost_centres')->nullOnDelete();
                $table->string('description');
                $table->decimal('quantity', 12, 2)->default(1);
                $table->decimal('unit_price', 14, 2);
                $table->decimal('discount_percent', 5, 2)->default(0);
                $table->decimal('line_total', 14, 2);
                $table->decimal('vat_amount', 14, 2)->default(0);
                $table->unsignedSmallInteger('position')->default(0);
            });
        }

        // Where a credit note's value went: against an invoice/bill, or refunded (payment).
        Schema::create('acc_credit_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_note_id')->constrained('acc_credit_notes')->cascadeOnDelete();
            $table->string('document_type')->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('acc_payments')->nullOnDelete(); // refunds
            $table->date('date');
            $table->decimal('amount', 14, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['document_type', 'document_id']);
        });

        Schema::create('acc_fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('location')->nullable();
            $table->foreignId('asset_account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->foreignId('accumulated_account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->foreignId('expense_account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('acc_cost_centres')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('acc_contacts')->nullOnDelete();
            $table->foreignId('bill_id')->nullable()->constrained('acc_bills')->nullOnDelete();
            $table->date('purchase_date');
            $table->decimal('cost', 14, 2);
            $table->decimal('residual_value', 14, 2)->default(0);
            $table->string('method', 20)->default('straight_line'); // straight_line | reducing_balance | none
            $table->unsignedSmallInteger('useful_life_months')->nullable();
            $table->decimal('rate_percent', 6, 2)->nullable(); // reducing balance: % per year
            $table->date('depreciation_start');
            $table->decimal('opening_accumulated', 14, 2)->default(0); // depreciation before it came onto this system
            $table->string('status', 20)->default('active'); // active | disposed
            $table->date('disposed_on')->nullable();
            $table->decimal('disposal_proceeds', 14, 2)->nullable();
            $table->foreignId('acquisition_journal_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
            $table->foreignId('disposal_journal_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('acc_asset_depreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_asset_id')->constrained('acc_fixed_assets')->cascadeOnDelete();
            $table->string('period', 7); // Y-m
            $table->decimal('amount', 14, 2);
            $table->foreignId('journal_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
            $table->timestamps();
            $table->unique(['fixed_asset_id', 'period']);
        });

        Schema::create('acc_year_ends', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year'); // calendar year the financial year starts in
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 10)->default('closed'); // closed | reopened
            $table->decimal('net_profit', 14, 2)->default(0);
            $table->foreignId('journal_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index('year');
        });

        Schema::table('acc_settings', function (Blueprint $table) {
            $table->string('quote_prefix', 10)->default('QUO-');
            $table->string('po_prefix', 10)->default('PO-');
            $table->string('credit_note_prefix', 10)->default('CN-');
            $table->unsignedSmallInteger('quote_valid_days')->default(30);
            $table->text('quote_terms')->nullable();
            $table->text('email_message')->nullable(); // shown above documents sent by email
            $table->string('email_reply_to')->nullable();
        });

        ChartOfAccounts::ensure();
    }

    public function down(): void
    {
        Schema::table('acc_settings', function (Blueprint $table) {
            $table->dropColumn(['quote_prefix', 'po_prefix', 'credit_note_prefix', 'quote_valid_days', 'quote_terms', 'email_message', 'email_reply_to']);
        });
        foreach (['acc_year_ends', 'acc_asset_depreciations', 'acc_fixed_assets', 'acc_credit_allocations', 'acc_credit_note_lines', 'acc_estimate_lines', 'acc_credit_notes', 'acc_estimates'] as $t) {
            Schema::dropIfExists($t);
        }
        foreach (['acc_invoices', 'acc_bills'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropColumn(['amount_credited', 'emailed_at']));
        }
        foreach (['acc_journal_lines', 'acc_invoice_lines', 'acc_bill_lines'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropConstrainedForeignId('cost_centre_id');
            });
        }
        Schema::dropIfExists('acc_cost_centres');
    }
};
