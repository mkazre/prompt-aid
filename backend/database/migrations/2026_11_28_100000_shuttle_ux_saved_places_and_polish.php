<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shuttle UX upgrade:
 *  - saved_places: a patient's Home / Work / custom places (booking suggestions);
 *  - rides.near_pickup_notified_at: the "driver ~2 min away" alert is sent once;
 *  - ride_reviews.tags: compliment / issue chips on the patient's rating.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('saved_places')) {
            Schema::create('saved_places', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('kind', 10)->default('custom'); // home | work | custom
                $table->string('label', 60);
                $table->string('address', 255);
                $table->decimal('lat', 10, 7);
                $table->decimal('lng', 10, 7);
                $table->string('icon', 30)->nullable();
                $table->timestamps();
                $table->index(['user_id', 'kind']);
            });
        }

        if (Schema::hasTable('rides') && ! Schema::hasColumn('rides', 'near_pickup_notified_at')) {
            Schema::table('rides', function (Blueprint $table) {
                $table->timestamp('near_pickup_notified_at')->nullable();
            });
        }

        if (Schema::hasTable('ride_reviews') && ! Schema::hasColumn('ride_reviews', 'tags')) {
            Schema::table('ride_reviews', function (Blueprint $table) {
                $table->json('tags')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ride_reviews', 'tags')) {
            Schema::table('ride_reviews', fn (Blueprint $t) => $t->dropColumn('tags'));
        }
        if (Schema::hasColumn('rides', 'near_pickup_notified_at')) {
            Schema::table('rides', fn (Blueprint $t) => $t->dropColumn('near_pickup_notified_at'));
        }
        Schema::dropIfExists('saved_places');
    }
};
