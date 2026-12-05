<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM release C: the business customer portal (website /account/business), tickets linked to a
 * customer, and the credentialing centre (HPCSA / SAPC / BHF / indemnity … with expiry reminders).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Portal access for a person at a customer.
        Schema::table('crm_people', function (Blueprint $table) {
            if (! Schema::hasColumn('crm_people', 'portal_enabled')) {
                $table->boolean('portal_enabled')->default(false);
                $table->string('portal_token', 64)->nullable()->unique(); // set-password link for a new login
                $table->timestamp('portal_token_expires_at')->nullable();
                $table->timestamp('portal_invited_at')->nullable();
                $table->timestamp('portal_last_seen_at')->nullable();
            }
        });

        // A support ticket opened from the business portal belongs to that customer.
        Schema::table('support_tickets', function (Blueprint $table) {
            if (! Schema::hasColumn('support_tickets', 'contact_id')) {
                $table->foreignId('contact_id')->nullable()->constrained('acc_contacts')->nullOnDelete();
                $table->timestamp('first_response_at')->nullable(); // first staff reply (response-time reports)
            }
        });

        if (! Schema::hasTable('crm_credentials')) {
            Schema::create('crm_credentials', function (Blueprint $table) {
                $table->id();
                $table->foreignId('contact_id')->constrained('acc_contacts')->cascadeOnDelete();
                $table->string('type', 20); // hpcsa | sapc | sanc | bhf | indemnity | pharmacy_licence | cipc | tax | bbbee | coid | operating_licence | other
                $table->string('holder')->nullable(); // the practitioner it belongs to (blank = the business itself)
                $table->string('number', 80)->nullable();
                $table->string('issuer', 120)->nullable(); // e.g. the indemnity insurer
                $table->date('issued_on')->nullable();
                $table->date('expires_on')->nullable()->index();
                $table->string('file_path')->nullable();
                $table->string('original_name')->nullable();
                $table->string('status', 12)->default('verified'); // pending | verified | rejected
                $table->string('review_note')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('source', 10)->default('staff'); // staff | portal
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('superseded_at')->nullable(); // a newer verified one of the same type and holder replaced it
                $table->smallInteger('notified_days')->nullable(); // last expiry warning sent (60, 30, 7, 0 = expired)
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['contact_id', 'type', 'superseded_at']);
            });
        }

        Schema::table('acc_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_settings', 'portal_enabled')) {
                $table->boolean('portal_enabled')->default(true);
                $table->string('credential_notice_days', 30)->default('60,30,7');
                $table->boolean('credential_notify_customer')->default(true);
                $table->json('credential_rules')->nullable(); // segment => required credential types
            }
        });

        $this->seedBusinessFaqs();
    }

    /** Starter knowledge-base articles for business customers (only once; staff edit them under Help centre → FAQs). */
    private function seedBusinessFaqs(): void
    {
        if (! Schema::hasTable('faqs') || ! Schema::hasTable('faq_categories') || DB::table('faqs')->where('audience', 'business')->exists()) {
            return;
        }
        $now = now();
        $cat = DB::table('faq_categories')->where('slug', 'business-customers')->value('id')
            ?? DB::table('faq_categories')->insertGetId(['name' => 'Business customers', 'slug' => 'business-customers', 'description' => 'For practices, pharmacies and other businesses working with Prompt Aid.',
                'sort' => 90, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $faqs = [
            ['How do I give a colleague access to our business portal?', '<p>Ask your Prompt Aid account manager (or open a support ticket in the portal) with your colleague\'s name and work email. They receive an invitation to set up a login. Only your main contact and the people who receive invoices can see invoices and the statement.</p>'],
            ['How do I accept a proposal or sign a contract?', '<p>Open <strong>Proposals</strong> or <strong>Contracts</strong> in the business portal and choose <strong>Read &amp; decide</strong> or <strong>Read &amp; sign</strong>. You sign on screen with your finger or mouse; we record your name, the date and time. A signed contract cannot be changed: ask us for an amendment instead.</p>'],
            ['Where do I find our invoices and statement, and how do we pay?', '<p>Open <strong>Invoices &amp; statement</strong>. Each invoice can be viewed and printed as a PDF, and <strong>Statement of account</strong> shows everything billed and paid. Pay by EFT to the bank account on the invoice and use the invoice number as the reference.</p>'],
            ['Why do you need our HPCSA, SAPC, BHF and indemnity documents?', '<p>To list and refer patients to a healthcare provider we must confirm that the practice and its practitioners are registered and covered: HPCSA or SAPC registration, a BHF practice number and professional indemnity cover. We keep copies on file and remind you before they expire.</p>'],
            ['How do I upload a renewed registration or indemnity certificate?', '<p>Open <strong>Registrations &amp; licences</strong> in the business portal, choose the document type, add the number and expiry date and attach the PDF or photo. We check it (usually within one working day) and let you know. HPCSA and SAPC annual registrations normally run to 31 March.</p>'],
            ['What happens if a registration or our indemnity cover expires?', '<p>We remind you 60, 30 and 7 days before the expiry date and again when it expires. If a required document stays expired we may have to pause your listing or referrals until we receive the renewed one, so please upload it as soon as you have it.</p>'],
            ['How do I follow up on a support request?', '<p>Open <strong>Support</strong> in the business portal. Everyone at your business with portal access can see and reply to its tickets, and you are notified when we reply.</p>'],
        ];
        $sort = 900;
        foreach ($faqs as [$q, $a]) {
            DB::table('faqs')->insert(['faq_category_id' => $cat, 'question' => $q, 'answer' => $a, 'audience' => 'business', 'sort' => $sort++, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_credentials');
        Schema::table('support_tickets', function (Blueprint $table) {
            if (Schema::hasColumn('support_tickets', 'contact_id')) {
                $table->dropConstrainedForeignId('contact_id');
                $table->dropColumn('first_response_at');
            }
        });
        Schema::table('crm_people', function (Blueprint $table) {
            foreach (['portal_enabled', 'portal_token', 'portal_token_expires_at', 'portal_invited_at', 'portal_last_seen_at'] as $c) {
                if (Schema::hasColumn('crm_people', $c)) {
                    if ($c === 'portal_token') {
                        $table->dropUnique(['portal_token']);
                    }
                    $table->dropColumn($c);
                }
            }
        });
        Schema::table('acc_settings', function (Blueprint $table) {
            foreach (['portal_enabled', 'credential_notice_days', 'credential_notify_customer', 'credential_rules'] as $c) {
                if (Schema::hasColumn('acc_settings', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
