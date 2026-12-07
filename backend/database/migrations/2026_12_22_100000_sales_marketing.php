<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales release D (marketing): saved audiences (segments), email campaigns with opens / clicks / unsubscribes,
 * automatic email sequences for leads, website sign-up forms, the do-not-email list, and campaign attribution
 * on leads and deals for ROI.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mkt_segments')) {
            Schema::create('mkt_segments', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80)->unique();
                $table->string('description')->nullable();
                $table->json('rules'); // audiences + filters, see SegmentService
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('mkt_campaigns')) {
            Schema::create('mkt_campaigns', function (Blueprint $table) {
                $table->id();
                $table->string('code', 24)->unique(); // in tracked links (?utm_campaign=) and forms
                $table->string('name', 120);
                $table->string('kind', 12)->default('email'); // email | event | ads | print | other
                $table->string('status', 12)->default('draft'); // draft | scheduled | sending | sent | cancelled
                $table->foreignId('segment_id')->nullable()->constrained('mkt_segments')->nullOnDelete();
                $table->string('subject')->nullable();
                $table->string('preheader')->nullable();
                $table->longText('body')->nullable(); // HTML from the editor
                $table->dateTime('scheduled_at')->nullable();
                $table->dateTime('started_at')->nullable();
                $table->dateTime('sent_at')->nullable();
                $table->decimal('cost', 14, 2)->default(0); // excl. VAT, for ROI
                $table->foreignId('bill_id')->nullable()->constrained('acc_bills')->nullOnDelete(); // supplier bill for the cost
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['status', 'scheduled_at']);
            });
        }
        if (! Schema::hasTable('mkt_sequences')) {
            Schema::create('mkt_sequences', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120)->unique();
                $table->string('description')->nullable();
                $table->string('trigger', 12)->default('manual'); // manual | new_lead
                $table->json('trigger_rules')->nullable(); // for new_lead: segments / sources / campaign
                $table->foreignId('campaign_id')->nullable()->constrained('mkt_campaigns')->nullOnDelete(); // ROI + link tracking
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('mkt_sequence_steps')) {
            Schema::create('mkt_sequence_steps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sequence_id')->constrained('mkt_sequences')->cascadeOnDelete();
                $table->unsignedSmallInteger('position');
                $table->unsignedSmallInteger('delay_days')->default(0); // after the previous step (the first: after joining)
                $table->string('subject');
                $table->longText('body');
                $table->timestamps();
                $table->unique(['sequence_id', 'position']);
            });
        }
        if (! Schema::hasTable('mkt_enrollments')) {
            Schema::create('mkt_enrollments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sequence_id')->constrained('mkt_sequences')->cascadeOnDelete();
                $table->foreignId('lead_id')->constrained('crm_leads')->cascadeOnDelete();
                $table->unsignedSmallInteger('steps_sent')->default(0);
                $table->dateTime('next_at')->nullable();
                $table->string('status', 10)->default('active'); // active | completed | stopped
                $table->string('stop_reason')->nullable();
                $table->foreignId('enrolled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['sequence_id', 'lead_id']);
                $table->index(['status', 'next_at']);
            });
        }
        if (! Schema::hasTable('mkt_forms')) {
            Schema::create('mkt_forms', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->unique(); // /join/{slug}
                $table->string('title', 120);
                $table->text('intro')->nullable();
                $table->string('button_label', 40)->default('Send');
                $table->text('thank_you')->nullable();
                $table->json('fields')->nullable(); // optional fields shown: title, phone, segment, city, province, message
                $table->string('default_segment', 20)->nullable();
                $table->foreignId('campaign_id')->nullable()->constrained('mkt_campaigns')->nullOnDelete();
                $table->foreignId('sequence_id')->nullable()->constrained('mkt_sequences')->nullOnDelete();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('views')->default(0);
                $table->unsignedInteger('submissions')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        // One row per email sent (campaign or sequence step): delivery, opens, clicks, unsubscribes.
        if (! Schema::hasTable('mkt_messages')) {
            Schema::create('mkt_messages', function (Blueprint $table) {
                $table->id();
                $table->string('token', 40)->unique();
                $table->foreignId('campaign_id')->nullable()->constrained('mkt_campaigns')->cascadeOnDelete();
                $table->foreignId('enrollment_id')->nullable()->constrained('mkt_enrollments')->cascadeOnDelete();
                $table->unsignedSmallInteger('step')->nullable();
                $table->string('email');
                $table->string('name')->nullable();
                $table->string('recipient_type', 12); // lead | person | subscriber
                $table->unsignedBigInteger('recipient_id');
                $table->unsignedBigInteger('lead_id')->nullable();
                $table->unsignedBigInteger('contact_id')->nullable(); // customer
                $table->string('status', 10)->default('queued'); // queued | sent | failed | skipped
                $table->string('error')->nullable();
                $table->dateTime('sent_at')->nullable();
                $table->dateTime('opened_at')->nullable();
                $table->unsignedInteger('opens')->default(0);
                $table->dateTime('clicked_at')->nullable();
                $table->unsignedInteger('clicks')->default(0);
                $table->dateTime('unsubscribed_at')->nullable();
                $table->timestamps();
                $table->index(['campaign_id', 'status']);
                $table->unique(['campaign_id', 'email']);
                $table->index('lead_id');
                $table->index('contact_id');
            });
        }
        if (! Schema::hasTable('mkt_clicks')) {
            Schema::create('mkt_clicks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('message_id')->constrained('mkt_messages')->cascadeOnDelete();
                $table->string('url', 1000);
                $table->dateTime('clicked_at');
                $table->index('message_id');
            });
        }
        // Do-not-email list: checked before every marketing email.
        if (! Schema::hasTable('mkt_suppressions')) {
            Schema::create('mkt_suppressions', function (Blueprint $table) {
                $table->id();
                $table->string('email')->unique();
                $table->string('reason', 20)->default('unsubscribed'); // unsubscribed | bounced | complaint | manual
                $table->string('source')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('crm_leads') && ! Schema::hasColumn('crm_leads', 'campaign_id')) {
            Schema::table('crm_leads', function (Blueprint $table) {
                $table->foreignId('campaign_id')->nullable()->constrained('mkt_campaigns')->nullOnDelete();
            });
        }
        if (Schema::hasTable('sales_opportunities') && ! Schema::hasColumn('sales_opportunities', 'campaign_id')) {
            Schema::table('sales_opportunities', function (Blueprint $table) {
                $table->foreignId('campaign_id')->nullable()->constrained('mkt_campaigns')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['sales_opportunities', 'crm_leads'] as $t) {
            if (Schema::hasColumn($t, 'campaign_id')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('campaign_id');
                });
            }
        }
        foreach (['mkt_clicks', 'mkt_messages', 'mkt_forms', 'mkt_enrollments', 'mkt_sequence_steps', 'mkt_sequences', 'mkt_campaigns', 'mkt_segments', 'mkt_suppressions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
