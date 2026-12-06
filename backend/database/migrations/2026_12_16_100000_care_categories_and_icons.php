<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Care categories (the round icons on the website: GPs, dentists, labs, pharmacies...)
 * become editable in Staff → Site → Care categories, with an icon from the Prompt Aid
 * library and a colour. Shop categories get the same icon + colour fields.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('care_categories')) {
            Schema::create('care_categories', function (Blueprint $t) {
                $t->id();
                $t->string('key', 40)->nullable()->unique(); // built-in category key; null for ones staff add
                $t->string('label')->nullable();
                $t->string('description')->nullable();
                $t->string('url', 500)->nullable();
                $t->string('icon', 80)->nullable();
                $t->string('tone', 20)->nullable();
                $t->string('color', 7)->nullable();
                $t->string('image')->nullable();
                $t->unsignedInteger('sort')->default(0);
                $t->boolean('is_visible')->default(true);
                $t->boolean('in_menu')->default(true);
                $t->timestamps();
            });

            $now = now();
            $rows = [
                ['gp', 'pa-stethoscope', 'red'], ['dentists', 'pa-tooth', 'blue'], ['specialists', 'pa-graduation-cap', 'violet'],
                ['virtual', 'pa-video', 'teal'], ['allied', 'pa-hand-heart', 'amber'], ['radiology', 'pa-scan-line', 'navy'],
                ['laboratories', 'pa-microscope', 'blue'], ['clinics', 'pa-hospital', 'teal'], ['pharmacy', 'pa-pill', 'red'],
                ['shuttle', 'pa-van', 'amber'],
            ];
            foreach ($rows as $i => [$key, $icon, $tone]) {
                DB::table('care_categories')->insert(['key' => $key, 'icon' => $icon, 'tone' => $tone, 'sort' => ($i + 1) * 10, 'is_visible' => true, 'in_menu' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        Schema::table('service_categories', function (Blueprint $t) {
            if (! Schema::hasColumn('service_categories', 'glyph')) {
                $t->string('glyph', 80)->nullable()->after('icon');
            }
            if (! Schema::hasColumn('service_categories', 'tone')) {
                $t->string('tone', 20)->nullable()->after('glyph');
            }
            if (! Schema::hasColumn('service_categories', 'color')) {
                $t->string('color', 7)->nullable()->after('tone');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('care_categories');
        Schema::table('service_categories', function (Blueprint $t) {
            $t->dropColumn(['glyph', 'tone', 'color']);
        });
    }
};
