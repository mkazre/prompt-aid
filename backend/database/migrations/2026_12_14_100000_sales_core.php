<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sales suite release A: opportunities (stages, probability, forecast category), price books, opportunity products,
 * discount approvals, and the link from CRM proposals back to the opportunity they quote.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_stages')) {
            Schema::create('sales_stages', function (Blueprint $table) {
                $table->id();
                $table->string('name', 60);
                $table->unsignedTinyInteger('probability')->default(10); // % chance of winning at this stage
                $table->string('forecast_category', 12)->default('pipeline'); // pipeline | best_case | commit | closed | omitted
                $table->boolean('is_won')->default(false);
                $table->boolean('is_lost')->default(false);
                $table->string('color', 9)->default('#6b7280');
                $table->unsignedSmallInteger('sort')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
            $now = now();
            foreach ([
                ['Qualify', 10, 'pipeline', '#94a3b8'], ['Needs analysis', 25, 'pipeline', '#60a5fa'], ['Proposal / quote', 50, 'best_case', '#a78bfa'],
                ['Negotiation', 75, 'commit', '#f59e0b'], ['Closed won', 100, 'closed', '#16a34a'], ['Closed lost', 0, 'omitted', '#dc2626'],
            ] as $i => [$name, $prob, $cat, $color]) {
                DB::table('sales_stages')->insert(['name' => $name, 'probability' => $prob, 'forecast_category' => $cat, 'color' => $color, 'sort' => ($i + 1) * 10,
                    'is_won' => $name === 'Closed won', 'is_lost' => $name === 'Closed lost', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (! Schema::hasTable('sales_price_books')) {
            Schema::create('sales_price_books', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80);
                $table->string('segment', 20)->nullable(); // used by default for this kind of customer
                $table->text('description')->nullable();
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
            DB::table('sales_price_books')->insert(['name' => 'Standard', 'is_default' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        if (! Schema::hasTable('sales_price_book_entries')) {
            Schema::create('sales_price_book_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('price_book_id')->constrained('sales_price_books')->cascadeOnDelete();
                $table->foreignId('item_id')->constrained('crm_items')->cascadeOnDelete();
                $table->decimal('unit_price', 14, 2);
                $table->decimal('max_discount', 5, 2)->nullable(); // a rep may give up to this % without approval (blank = Settings)
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['price_book_id', 'item_id']);
            });
        }

        if (! Schema::hasTable('sales_opportunities')) {
            Schema::create('sales_opportunities', function (Blueprint $table) {
                $table->id();
                $table->string('number', 20)->nullable()->unique();
                $table->string('name');
                $table->foreignId('contact_id')->constrained('acc_contacts')->restrictOnDelete(); // the customer (account)
                $table->foreignId('lead_id')->nullable()->constrained('crm_leads')->nullOnDelete();
                $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('stage_id')->constrained('sales_stages')->restrictOnDelete();
                $table->string('type', 12)->default('new'); // new | upsell | renewal
                $table->foreignId('source_id')->nullable()->constrained('crm_lead_sources')->nullOnDelete();
                $table->foreignId('price_book_id')->nullable()->constrained('sales_price_books')->nullOnDelete();
                $table->decimal('amount', 14, 2)->default(0); // excl. VAT (sum of the products, or typed in when there are none)
                $table->unsignedTinyInteger('probability')->default(10);
                $table->string('forecast_category', 12)->default('pipeline');
                $table->date('close_date');
                $table->string('next_step')->nullable();
                $table->text('description')->nullable();
                $table->string('status', 8)->default('open'); // open | won | lost
                $table->string('lost_reason')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamp('stage_changed_at')->nullable();
                $table->timestamp('last_activity_at')->nullable();
                $table->decimal('max_discount', 5, 2)->default(0); // highest line discount
                $table->string('approval_status', 10)->default('none'); // none | needed | pending | approved | rejected
                $table->decimal('approved_discount', 5, 2)->nullable(); // discount the approval covers
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['status', 'close_date']);
                $table->index(['owner_id', 'status']);
            });
        }
        if (! Schema::hasTable('sales_opportunity_lines')) {
            Schema::create('sales_opportunity_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('opportunity_id')->constrained('sales_opportunities')->cascadeOnDelete();
                $table->foreignId('item_id')->nullable()->constrained('crm_items')->nullOnDelete();
                $table->string('description');
                $table->decimal('quantity', 12, 2)->default(1);
                $table->decimal('list_price', 14, 2)->default(0); // from the price book
                $table->decimal('discount_percent', 5, 2)->default(0);
                $table->decimal('line_total', 14, 2)->default(0); // excl. VAT, after discount
                $table->foreignId('tax_rate_id')->nullable()->constrained('acc_tax_rates')->nullOnDelete();
                $table->foreignId('account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
                $table->unsignedSmallInteger('position')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('sales_stage_history')) {
            Schema::create('sales_stage_history', function (Blueprint $table) {
                $table->id();
                $table->foreignId('opportunity_id')->constrained('sales_opportunities')->cascadeOnDelete();
                $table->foreignId('from_stage_id')->nullable()->constrained('sales_stages')->nullOnDelete();
                $table->foreignId('to_stage_id')->nullable()->constrained('sales_stages')->nullOnDelete();
                $table->decimal('amount', 14, 2)->default(0);
                $table->unsignedTinyInteger('probability')->default(0);
                $table->date('close_date')->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->nullable();
            });
        }
        if (! Schema::hasTable('sales_approvals')) {
            Schema::create('sales_approvals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('opportunity_id')->constrained('sales_opportunities')->cascadeOnDelete();
                $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $table->decimal('discount', 5, 2); // highest line discount asked for
                $table->decimal('amount', 14, 2)->default(0); // deal value at the time
                $table->string('level', 8)->default('manager'); // manager | admin
                $table->string('reason', 500)->nullable();
                $table->string('status', 10)->default('pending'); // pending | approved | rejected | withdrawn
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->string('decision_note', 500)->nullable();
                $table->timestamps();
                $table->index(['status', 'level']);
            });
        }

        Schema::table('crm_proposals', function (Blueprint $table) {
            if (! Schema::hasColumn('crm_proposals', 'opportunity_id')) {
                $table->foreignId('opportunity_id')->nullable()->constrained('sales_opportunities')->nullOnDelete();
            }
        });
        Schema::table('acc_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_settings', 'opportunity_prefix')) {
                $table->string('opportunity_prefix', 10)->default('OPP-');
                $table->decimal('sales_rep_max_discount', 5, 2)->default(10);    // reps give up to this without approval
                $table->decimal('sales_manager_max_discount', 5, 2)->default(25); // managers approve up to this; above needs a sales admin
                $table->boolean('sales_win_on_accept')->default(true);           // an accepted proposal closes its opportunity as won
            }
        });
    }

    public function down(): void
    {
        Schema::table('crm_proposals', function (Blueprint $table) {
            if (Schema::hasColumn('crm_proposals', 'opportunity_id')) {
                $table->dropConstrainedForeignId('opportunity_id');
            }
        });
        foreach (['sales_approvals', 'sales_stage_history', 'sales_opportunity_lines', 'sales_opportunities', 'sales_price_book_entries', 'sales_price_books', 'sales_stages'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('acc_settings', function (Blueprint $table) {
            foreach (['opportunity_prefix', 'sales_rep_max_discount', 'sales_manager_max_discount', 'sales_win_on_accept'] as $c) {
                if (Schema::hasColumn('acc_settings', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
