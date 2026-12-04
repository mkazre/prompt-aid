<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM release A: leads (statuses, sources, board), customers (the accounting customer record plus CRM fields),
 * the people at each customer, activities and reminders, a products & services catalogue, proposals
 * (accepted online, converted to accounting quotes / invoices) and contracts (signed online, renewals).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Customers are acc_contacts: the CRM adds who owns them and what kind of business they are.
        Schema::table('acc_contacts', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_contacts', 'segment')) {
                $table->string('segment', 20)->nullable()->index(); // practice | clinic | pharmacy | lab | transport | corporate | scheme | partner | other
                $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete(); // account manager
                $table->string('website')->nullable();
                $table->string('city', 80)->nullable();
                $table->string('province', 30)->nullable();
                $table->string('crm_status', 12)->nullable(); // prospect | active | at_risk | churned
                $table->unsignedBigInteger('lead_id')->nullable(); // the lead it was converted from
                $table->timestamp('last_activity_at')->nullable();
            }
        });

        if (! Schema::hasTable('crm_lead_statuses')) {
            Schema::create('crm_lead_statuses', function (Blueprint $table) {
                $table->id();
                $table->string('name', 60);
                $table->string('color', 9)->default('#6b7280');
                $table->unsignedSmallInteger('sort')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('crm_lead_sources')) {
            Schema::create('crm_lead_sources', function (Blueprint $table) {
                $table->id();
                $table->string('name', 60)->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('crm_leads')) {
            Schema::create('crm_leads', function (Blueprint $table) {
                $table->id();
                $table->string('reference', 20)->unique();
                $table->string('name'); // the person we speak to
                $table->string('company')->nullable();
                $table->string('title', 80)->nullable();
                $table->string('email')->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('website')->nullable();
                $table->string('segment', 20)->nullable();
                $table->string('city', 80)->nullable();
                $table->string('province', 30)->nullable();
                $table->text('description')->nullable();
                $table->decimal('value', 14, 2)->nullable(); // estimated monthly or deal value
                $table->foreignId('status_id')->nullable()->constrained('crm_lead_statuses')->nullOnDelete();
                $table->foreignId('source_id')->nullable()->constrained('crm_lead_sources')->nullOnDelete();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedInteger('position')->default(0); // order on the board
                $table->boolean('is_lost')->default(false);
                $table->string('lost_reason')->nullable();
                $table->boolean('is_junk')->default(false);
                $table->foreignId('contact_id')->nullable()->constrained('acc_contacts')->nullOnDelete(); // converted to this customer
                $table->timestamp('converted_at')->nullable();
                $table->timestamp('last_contacted_at')->nullable();
                $table->timestamp('consent_at')->nullable(); // POPIA: gave their details to be contacted
                $table->string('origin_type')->nullable(); // ProviderApplication, ContactMessage, web form
                $table->unsignedBigInteger('origin_id')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['is_lost', 'contact_id']);
                $table->index(['origin_type', 'origin_id']);
            });
        }
        // The people at a customer (practice manager, owner, finance contact…).
        if (! Schema::hasTable('crm_people')) {
            Schema::create('crm_people', function (Blueprint $table) {
                $table->id();
                $table->foreignId('contact_id')->constrained('acc_contacts')->cascadeOnDelete();
                $table->string('first_name', 80);
                $table->string('last_name', 80)->nullable();
                $table->string('job_title', 80)->nullable();
                $table->string('email')->nullable();
                $table->string('phone', 40)->nullable();
                $table->boolean('is_primary')->default(false);
                $table->boolean('gets_invoices')->default(false);
                $table->boolean('gets_contracts')->default(false);
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // website login (portal)
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        // Timeline: notes, calls, meetings, emails on a lead or a customer.
        if (! Schema::hasTable('crm_activities')) {
            Schema::create('crm_activities', function (Blueprint $table) {
                $table->id();
                $table->string('subject_type', 20); // lead | customer
                $table->unsignedBigInteger('subject_id');
                $table->string('kind', 12)->default('note'); // note | call | meeting | email | visit | system
                $table->string('summary');
                $table->text('body')->nullable();
                $table->string('outcome', 20)->nullable(); // reached | voicemail | no_answer | interested | not_interested
                $table->timestamp('occurred_at');
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['subject_type', 'subject_id', 'occurred_at']);
            });
        }
        if (! Schema::hasTable('crm_reminders')) {
            Schema::create('crm_reminders', function (Blueprint $table) {
                $table->id();
                $table->string('subject_type', 20);
                $table->unsignedBigInteger('subject_id');
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // who is reminded
                $table->dateTime('remind_at')->index();
                $table->string('note');
                $table->timestamp('notified_at')->nullable();
                $table->timestamp('done_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['subject_type', 'subject_id']);
            });
        }
        // Products & services we sell (listing plans, corporate wellness, set-up fees…).
        if (! Schema::hasTable('crm_items')) {
            Schema::create('crm_items', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('unit', 30)->nullable(); // month, employee, visit, once
                $table->decimal('unit_price', 14, 2)->default(0);
                $table->foreignId('tax_rate_id')->nullable()->constrained('acc_tax_rates')->nullOnDelete();
                $table->foreignId('account_id')->nullable()->constrained('acc_accounts')->nullOnDelete(); // income account
                $table->string('group', 60)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('crm_proposals')) {
            Schema::create('crm_proposals', function (Blueprint $table) {
                $table->id();
                $table->string('number', 20)->nullable()->unique();
                $table->string('subject');
                $table->foreignId('lead_id')->nullable()->constrained('crm_leads')->nullOnDelete();
                $table->foreignId('contact_id')->nullable()->constrained('acc_contacts')->nullOnDelete();
                $table->string('to_name')->nullable();
                $table->string('to_email')->nullable();
                $table->date('date');
                $table->date('valid_until')->nullable();
                $table->string('status', 12)->default('draft'); // draft | sent | viewed | accepted | declined | expired | void
                $table->text('content')->nullable(); // markdown (raw HTML stripped when shown)
                $table->text('terms')->nullable();
                $table->decimal('subtotal', 14, 2)->default(0);
                $table->decimal('vat_total', 14, 2)->default(0);
                $table->decimal('total', 14, 2)->default(0);
                $table->string('token', 64)->unique();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('viewed_at')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->string('signer_name')->nullable();
                $table->string('signer_email')->nullable();
                $table->mediumText('signature')->nullable(); // drawn signature (PNG data URL)
                $table->string('signer_ip', 45)->nullable();
                $table->string('decline_reason')->nullable();
                $table->foreignId('estimate_id')->nullable()->constrained('acc_estimates')->nullOnDelete();
                $table->foreignId('invoice_id')->nullable()->constrained('acc_invoices')->nullOnDelete();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index('status');
            });
        }
        if (! Schema::hasTable('crm_proposal_lines')) {
            Schema::create('crm_proposal_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('proposal_id')->constrained('crm_proposals')->cascadeOnDelete();
                $table->foreignId('item_id')->nullable()->constrained('crm_items')->nullOnDelete();
                $table->foreignId('account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
                $table->foreignId('tax_rate_id')->nullable()->constrained('acc_tax_rates')->nullOnDelete();
                $table->string('description');
                $table->decimal('quantity', 12, 2)->default(1);
                $table->decimal('unit_price', 14, 2)->default(0);
                $table->decimal('discount_percent', 5, 2)->default(0);
                $table->decimal('line_total', 14, 2)->default(0);
                $table->decimal('vat_amount', 14, 2)->default(0);
                $table->unsignedSmallInteger('position')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('crm_contract_types')) {
            Schema::create('crm_contract_types', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80)->unique();
                $table->text('template')->nullable(); // markdown with {placeholders}
                $table->unsignedSmallInteger('default_months')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('crm_contracts')) {
            Schema::create('crm_contracts', function (Blueprint $table) {
                $table->id();
                $table->string('number', 20)->nullable()->unique();
                $table->foreignId('contact_id')->constrained('acc_contacts')->restrictOnDelete();
                $table->foreignId('type_id')->nullable()->constrained('crm_contract_types')->nullOnDelete();
                $table->foreignId('proposal_id')->nullable()->constrained('crm_proposals')->nullOnDelete();
                $table->string('subject');
                $table->decimal('value', 14, 2)->nullable(); // contract value (per year or in total)
                $table->date('start_date');
                $table->date('end_date')->nullable(); // blank = open-ended
                $table->boolean('auto_renew')->default(false);
                $table->unsignedSmallInteger('renewal_notice_days')->default(60);
                $table->string('status', 12)->default('draft'); // draft | sent | signed | terminated | void (active / expired follow from the dates)
                $table->mediumText('content')->nullable();
                $table->string('token', 64)->unique();
                $table->timestamp('sent_at')->nullable();
                $table->string('signer_name')->nullable();
                $table->string('signer_email')->nullable();
                $table->string('signer_title')->nullable();
                $table->mediumText('signature')->nullable();
                $table->string('signer_ip', 45)->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->string('content_hash', 64)->nullable(); // SHA-256 of what was signed
                $table->foreignId('countersigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('countersigned_at')->nullable();
                $table->timestamp('renewal_notified_at')->nullable();
                $table->date('terminated_on')->nullable();
                $table->string('termination_reason')->nullable();
                $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['status', 'end_date']);
            });
        }
        if (! Schema::hasTable('crm_contract_renewals')) {
            Schema::create('crm_contract_renewals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('contract_id')->constrained('crm_contracts')->cascadeOnDelete();
                $table->date('old_end_date')->nullable();
                $table->date('new_end_date');
                $table->decimal('old_value', 14, 2)->nullable();
                $table->decimal('new_value', 14, 2)->nullable();
                $table->string('note')->nullable();
                $table->foreignId('renewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        Schema::table('acc_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_settings', 'proposal_prefix')) {
                $table->string('proposal_prefix', 10)->default('PRO-');
                $table->string('contract_prefix', 10)->default('CON-');
                $table->unsignedSmallInteger('proposal_valid_days')->default(30);
                $table->text('proposal_terms')->nullable();
                $table->boolean('business_form_enabled')->default(true); // /business enquiry form → leads
            }
        });

        try {
            \App\Services\Crm\CrmCatalogue::ensure();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function down(): void
    {
        foreach (['crm_contract_renewals', 'crm_contracts', 'crm_contract_types', 'crm_proposal_lines', 'crm_proposals', 'crm_items',
            'crm_reminders', 'crm_activities', 'crm_people', 'crm_leads', 'crm_lead_sources', 'crm_lead_statuses'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('acc_contacts', function (Blueprint $table) {
            if (Schema::hasColumn('acc_contacts', 'owner_id')) {
                $table->dropConstrainedForeignId('owner_id');
            }
            foreach (['segment', 'website', 'city', 'province', 'crm_status', 'lead_id', 'last_activity_at'] as $c) {
                if (Schema::hasColumn('acc_contacts', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        Schema::table('acc_settings', function (Blueprint $table) {
            foreach (['proposal_prefix', 'contract_prefix', 'proposal_valid_days', 'proposal_terms', 'business_form_enabled'] as $c) {
                if (Schema::hasColumn('acc_settings', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
