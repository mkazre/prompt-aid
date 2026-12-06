<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales suite release C: commission plans (rates per deal type, a higher rate above target), external sales agents
 * (website portal, paid by supplier bill), the commission ledger (earned as the customer pays the deal's invoice)
 * and monthly payouts (payroll for staff, a bill for agents).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_commission_plans')) {
            Schema::create('sales_commission_plans', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80)->unique();
                $table->text('description')->nullable();
                $table->string('applies_to', 10)->default('staff'); // staff | agents | both
                $table->decimal('rate_new', 5, 2)->default(0); // % of the paid amount excl. VAT
                $table->decimal('rate_upsell', 5, 2)->default(0);
                $table->decimal('rate_renewal', 5, 2)->default(0);
                $table->decimal('accelerator_rate', 5, 2)->nullable(); // new + upsell rate once the month passes the threshold
                $table->unsignedSmallInteger('accelerator_from')->default(100); // % of the month's target
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('sales_commission_members')) {
            Schema::create('sales_commission_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('plan_id')->constrained('sales_commission_plans')->cascadeOnDelete();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete(); // one plan per rep
                $table->date('starts_on'); // invoices dated before this earn nothing under the plan
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sales_agents')) {
            Schema::create('sales_agents', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('company', 160)->nullable();
                $table->string('email', 190);
                $table->string('phone', 30)->nullable();
                $table->string('id_or_reg_number', 40)->nullable();
                $table->boolean('vat_registered')->default(false);
                $table->string('vat_number', 30)->nullable();
                $table->foreignId('plan_id')->nullable()->constrained('sales_commission_plans')->nullOnDelete();
                $table->foreignId('contact_id')->nullable()->constrained('acc_contacts')->nullOnDelete(); // supplier account for their bills
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // website login
                $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete(); // their contact at Prompt Aid
                $table->string('status', 10)->default('active'); // active | inactive
                $table->date('starts_on');
                $table->string('portal_token', 64)->nullable()->unique();
                $table->timestamp('portal_token_expires_at')->nullable();
                $table->timestamp('portal_invited_at')->nullable();
                $table->timestamp('portal_last_seen_at')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index('email');
            });
        }

        Schema::table('crm_leads', function (Blueprint $table) {
            if (! Schema::hasColumn('crm_leads', 'agent_id')) {
                $table->foreignId('agent_id')->nullable()->constrained('sales_agents')->nullOnDelete();
            }
        });
        Schema::table('sales_opportunities', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_opportunities', 'agent_id')) {
                $table->foreignId('agent_id')->nullable()->constrained('sales_agents')->nullOnDelete();
            }
        });

        if (! Schema::hasTable('sales_commission_payouts')) {
            Schema::create('sales_commission_payouts', function (Blueprint $table) {
                $table->id();
                $table->string('number', 20)->nullable()->unique();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // a staff rep …
                $table->foreignId('agent_id')->nullable()->constrained('sales_agents')->nullOnDelete(); // … or an agent
                $table->date('period'); // the month paid (first day)
                $table->decimal('amount', 14, 2);
                $table->string('method', 10); // payroll | bill
                $table->string('status', 10)->default('queued'); // queued | cancelled
                $table->unsignedBigInteger('payroll_input_id')->nullable();
                $table->foreignId('bill_id')->nullable()->constrained('acc_bills')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();
            });
        }

        // One row per earning event: a payee earns rate × the newly paid part of a deal's invoice (excl. VAT).
        // A refund / reversed payment adds a negative row, so the ledger always adds up to what was really collected.
        if (! Schema::hasTable('sales_commissions')) {
            Schema::create('sales_commissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('agent_id')->nullable()->constrained('sales_agents')->nullOnDelete();
                $table->foreignId('plan_id')->nullable()->constrained('sales_commission_plans')->nullOnDelete();
                $table->foreignId('opportunity_id')->nullable()->constrained('sales_opportunities')->nullOnDelete();
                $table->foreignId('invoice_id')->nullable()->constrained('acc_invoices')->nullOnDelete();
                $table->string('deal_type', 12)->default('new');
                $table->decimal('base', 14, 2); // paid amount excl. VAT this row covers (negative for a reversal)
                $table->decimal('rate', 6, 3); // effective % (blended when the row crosses the target)
                $table->decimal('amount', 14, 2);
                $table->date('earned_on');
                $table->string('status', 10)->default('pending'); // pending | paid | void
                $table->foreignId('payout_id')->nullable()->constrained('sales_commission_payouts')->nullOnDelete();
                $table->string('note', 255)->nullable();
                $table->timestamps();
                $table->index(['invoice_id', 'user_id']);
                $table->index(['invoice_id', 'agent_id']);
                $table->index(['earned_on', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_commissions');
        Schema::dropIfExists('sales_commission_payouts');
        foreach (['sales_opportunities', 'crm_leads'] as $t) {
            if (Schema::hasColumn($t, 'agent_id')) {
                Schema::table($t, fn (Blueprint $table) => $table->dropConstrainedForeignId('agent_id'));
            }
        }
        Schema::dropIfExists('sales_agents');
        Schema::dropIfExists('sales_commission_members');
        Schema::dropIfExists('sales_commission_plans');
    }
};
