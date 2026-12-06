<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales suite release B: territories (provinces + team), monthly targets, forecast calls
 * (the rep's call and the manager's adjustment), and field visits with GPS check-in / check-out.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_territories')) {
            Schema::create('sales_territories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80)->unique();
                $table->text('description')->nullable();
                $table->json('provinces')->nullable(); // customers in these provinces fall in this territory
                $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('color', 9)->default('#2563eb');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('sales_territory_user')) {
            Schema::create('sales_territory_user', function (Blueprint $table) {
                $table->id();
                $table->foreignId('territory_id')->constrained('sales_territories')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unique(['territory_id', 'user_id']);
            });
        }

        Schema::table('acc_contacts', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_contacts', 'territory_id')) {
                $table->foreignId('territory_id')->nullable()->constrained('sales_territories')->nullOnDelete();
                $table->decimal('lat', 10, 7)->nullable(); // where the customer is, for visit check-ins
                $table->decimal('lng', 10, 7)->nullable();
            }
        });
        Schema::table('sales_opportunities', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_opportunities', 'territory_id')) {
                $table->foreignId('territory_id')->nullable()->constrained('sales_territories')->nullOnDelete();
            }
        });

        // A month's target: for one rep (user_id) or the whole team (user_id null), optionally per territory.
        if (! Schema::hasTable('sales_targets')) {
            Schema::create('sales_targets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
                $table->foreignId('territory_id')->nullable()->constrained('sales_territories')->cascadeOnDelete();
                $table->date('month'); // first day of the month
                $table->decimal('amount', 14, 2)->default(0); // value of deals won (excl. VAT)
                $table->unsignedInteger('deals')->nullable(); // number of deals won
                $table->unsignedInteger('visits')->nullable(); // completed field visits
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['month', 'user_id']);
            });
        }

        // What each rep expects to close in a month, and the manager's adjusted figure.
        if (! Schema::hasTable('sales_forecast_calls')) {
            Schema::create('sales_forecast_calls', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('month');
                $table->decimal('amount', 14, 2)->nullable(); // the rep's call
                $table->string('note', 500)->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->decimal('manager_amount', 14, 2)->nullable();
                $table->string('manager_note', 500)->nullable();
                $table->foreignId('adjusted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('adjusted_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'month']);
            });
        }

        if (! Schema::hasTable('sales_visits')) {
            Schema::create('sales_visits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // the rep doing the visit
                $table->foreignId('contact_id')->constrained('acc_contacts')->cascadeOnDelete();
                $table->foreignId('opportunity_id')->nullable()->constrained('sales_opportunities')->nullOnDelete();
                $table->string('purpose', 160);
                $table->dateTime('planned_at');
                $table->string('status', 12)->default('planned'); // planned | in_progress | completed | cancelled
                $table->dateTime('checked_in_at')->nullable();
                $table->decimal('check_in_lat', 10, 7)->nullable();
                $table->decimal('check_in_lng', 10, 7)->nullable();
                $table->unsignedInteger('check_in_accuracy')->nullable(); // metres, as the phone reported
                $table->unsignedInteger('check_in_distance')->nullable(); // metres from the customer's saved location
                $table->boolean('off_site')->default(false); // checked in further than the allowed radius
                $table->dateTime('checked_out_at')->nullable();
                $table->decimal('check_out_lat', 10, 7)->nullable();
                $table->decimal('check_out_lng', 10, 7)->nullable();
                $table->string('outcome', 20)->nullable();
                $table->text('notes')->nullable();
                $table->string('next_step')->nullable();
                $table->string('cancel_reason')->nullable();
                $table->foreignId('activity_id')->nullable()->constrained('crm_activities')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['user_id', 'planned_at']);
                $table->index(['status', 'planned_at']);
            });
        }

        Schema::table('acc_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_settings', 'sales_visit_radius')) {
                $table->unsignedInteger('sales_visit_radius')->default(300); // metres: further than this is flagged as off-site
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_opportunities', function (Blueprint $table) {
            if (Schema::hasColumn('sales_opportunities', 'territory_id')) {
                $table->dropConstrainedForeignId('territory_id');
            }
        });
        Schema::table('acc_contacts', function (Blueprint $table) {
            if (Schema::hasColumn('acc_contacts', 'territory_id')) {
                $table->dropConstrainedForeignId('territory_id');
                $table->dropColumn(['lat', 'lng']);
            }
        });
        Schema::table('acc_settings', function (Blueprint $table) {
            if (Schema::hasColumn('acc_settings', 'sales_visit_radius')) {
                $table->dropColumn('sales_visit_radius');
            }
        });
        foreach (['sales_visits', 'sales_forecast_calls', 'sales_targets', 'sales_territory_user', 'sales_territories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
