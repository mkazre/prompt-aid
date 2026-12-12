<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Officers release B: shift attendance, GPS-verified visits to prospects, providers and outreach venues (not only
 * customers), the location-data consent record (POPIA), and transport claims linked to verified visits.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('field_consents')) {
            Schema::create('field_consents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('notice_version', 20);
                $table->timestamp('consented_at');
                $table->string('ip', 45)->nullable();
                $table->string('user_agent')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'revoked_at']);
            });
        }
        if (! Schema::hasTable('field_shifts')) {
            Schema::create('field_shifts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('work_date');
                $table->string('status', 12)->default('on_duty'); // on_duty | ended | not_closed
                $table->dateTime('started_at');
                $table->decimal('start_lat', 10, 7)->nullable();
                $table->decimal('start_lng', 10, 7)->nullable();
                $table->unsignedInteger('start_accuracy')->nullable();
                $table->dateTime('ended_at')->nullable();
                $table->decimal('end_lat', 10, 7)->nullable();
                $table->decimal('end_lng', 10, 7)->nullable();
                $table->unsignedInteger('end_accuracy')->nullable();
                $table->text('plan')->nullable(); // what the officer means to do today
                $table->text('end_note')->nullable();
                $table->timestamp('location_purged_at')->nullable(); // coordinates removed under the retention policy
                $table->timestamps();
                $table->unique(['user_id', 'work_date']);
                $table->index(['work_date', 'status']);
            });
        }
        if (Schema::hasTable('sales_visits') && ! Schema::hasColumn('sales_visits', 'kind')) {
            Schema::table('sales_visits', function (Blueprint $table) {
                $table->unsignedBigInteger('contact_id')->nullable()->change(); // prospects and outreach venues have no customer record
            });
            Schema::table('sales_visits', function (Blueprint $table) {
                $table->string('kind', 12)->default('customer'); // customer | lead | provider | outreach
                $table->foreignId('lead_id')->nullable()->constrained('crm_leads')->nullOnDelete();
                $table->foreignId('provider_application_id')->nullable()->constrained('provider_applications')->nullOnDelete();
                if (Schema::hasTable('mkt_campaigns')) {
                    $table->foreignId('campaign_id')->nullable()->constrained('mkt_campaigns')->nullOnDelete();
                } else {
                    $table->unsignedBigInteger('campaign_id')->nullable();
                }
                $table->string('venue_name', 160)->nullable(); // outreach: community hall, taxi rank, school…
                $table->decimal('venue_lat', 10, 7)->nullable();
                $table->decimal('venue_lng', 10, 7)->nullable();
                $table->foreignId('shift_id')->nullable()->constrained('field_shifts')->nullOnDelete();
                $table->timestamp('location_purged_at')->nullable();
                $table->index(['kind', 'status']);
            });
        }
        if (Schema::hasTable('crm_leads') && ! Schema::hasColumn('crm_leads', 'lat')) {
            Schema::table('crm_leads', function (Blueprint $table) {
                $table->decimal('lat', 10, 7)->nullable(); // saved from a verified visit, for the next check-in
                $table->decimal('lng', 10, 7)->nullable();
            });
        }
        if (Schema::hasTable('hr_expense_claim_lines') && ! Schema::hasColumn('hr_expense_claim_lines', 'visit_id')) {
            Schema::table('hr_expense_claim_lines', function (Blueprint $table) {
                $table->foreignId('visit_id')->nullable()->constrained('sales_visits')->nullOnDelete(); // the verified visit the trip was for
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('hr_expense_claim_lines', 'visit_id')) {
            Schema::table('hr_expense_claim_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('visit_id'));
        }
        if (Schema::hasColumn('crm_leads', 'lat')) {
            Schema::table('crm_leads', fn (Blueprint $table) => $table->dropColumn(['lat', 'lng']));
        }
        if (Schema::hasColumn('sales_visits', 'kind')) {
            Schema::table('sales_visits', function (Blueprint $table) {
                foreach (['lead_id', 'provider_application_id', 'shift_id'] as $c) {
                    $table->dropConstrainedForeignId($c);
                }
                if (Schema::hasTable('mkt_campaigns')) {
                    $table->dropConstrainedForeignId('campaign_id');
                } else {
                    $table->dropColumn('campaign_id');
                }
                $table->dropIndex(['kind', 'status']);
                $table->dropColumn(['kind', 'venue_name', 'venue_lat', 'venue_lng', 'location_purged_at']);
            });
        }
        Schema::dropIfExists('field_shifts');
        Schema::dropIfExists('field_consents');
    }
};
