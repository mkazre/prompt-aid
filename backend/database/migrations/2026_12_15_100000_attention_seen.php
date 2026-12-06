<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When each staff member last opened a list, so the sidebar / top bar can count what is new since then. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_attention_seen')) {
            Schema::create('user_attention_seen', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('key', 60);
                $table->timestamp('seen_at');
                $table->unique(['user_id', 'key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_attention_seen');
    }
};
