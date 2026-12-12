<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Officers release C: team chat (direct + department chats, encrypted at rest, flagging, logged oversight),
 * management announcements, daily activity reports and KPI targets for the scorecards.
 * Also encrypts the existing task-discussion messages (release A) at rest.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('team_conversations')) {
            Schema::create('team_conversations', function (Blueprint $table) {
                $table->id();
                $table->string('type', 12); // direct | department
                $table->foreignId('department_id')->nullable()->constrained('crm_departments')->cascadeOnDelete();
                $table->string('direct_key', 40)->nullable()->unique(); // "small-big" user ids for a direct chat
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('last_message_at')->nullable()->index();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('team_members')) {
            Schema::create('team_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('team_conversations')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('last_read_at')->nullable();
                $table->timestamp('notified_at')->nullable(); // one alert per unread burst
                $table->timestamps();
                $table->unique(['conversation_id', 'user_id']);
            });
        }
        if (! Schema::hasTable('team_messages')) {
            Schema::create('team_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('team_conversations')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('body')->nullable(); // encrypted at rest
                $table->string('file_path')->nullable(); // file contents encrypted at rest
                $table->text('original_name')->nullable(); // encrypted at rest
                $table->timestamp('removed_at')->nullable();
                $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['conversation_id', 'id']);
            });
        }
        if (! Schema::hasTable('team_flags')) {
            Schema::create('team_flags', function (Blueprint $table) {
                $table->id();
                $table->foreignId('message_id')->constrained('team_messages')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // who reported it
                $table->string('reason', 20); // inappropriate | patient_data | harassment | not_work | other
                $table->text('note')->nullable();
                $table->string('status', 10)->default('open'); // open | actioned | dismissed
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('outcome_note')->nullable();
                $table->timestamps();
                $table->unique(['message_id', 'user_id']);
                $table->index('status');
            });
        }
        if (! Schema::hasTable('team_announcements')) {
            Schema::create('team_announcements', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->text('body');
                $table->foreignId('department_id')->nullable()->constrained('crm_departments')->nullOnDelete(); // null = everyone
                $table->string('priority', 10)->default('normal'); // normal | important
                $table->boolean('requires_ack')->default(false);
                $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('published_at')->index();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('team_announcement_reads')) {
            Schema::create('team_announcement_reads', function (Blueprint $table) {
                $table->id();
                $table->foreignId('announcement_id')->constrained('team_announcements')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('read_at')->nullable();
                $table->timestamp('acknowledged_at')->nullable();
                $table->timestamps();
                $table->unique(['announcement_id', 'user_id']);
            });
        }
        if (! Schema::hasTable('officer_daily_reports')) {
            Schema::create('officer_daily_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('report_date');
                $table->string('status', 10)->default('draft'); // draft | submitted | returned | reviewed
                $table->text('achievements')->nullable();
                $table->text('challenges')->nullable();
                $table->text('plan_tomorrow')->nullable();
                $table->text('support_needed')->nullable();
                $table->json('metrics')->nullable(); // snapshot of the day's system activity at submission
                $table->timestamp('submitted_at')->nullable();
                $table->boolean('is_late')->default(false);
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_note')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'report_date']);
                $table->index(['report_date', 'status']);
            });
        }
        if (! Schema::hasTable('officer_kpi_targets')) {
            Schema::create('officer_kpi_targets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete(); // null = team default
                $table->string('metric', 30);
                $table->decimal('target', 10, 2);
                $table->timestamps();
                $table->index(['user_id', 'metric']);
            });
        }

        // Task discussions (release A) are team messages too: encrypt the existing text at rest.
        if (Schema::hasTable('crm_task_comments')) {
            DB::table('crm_task_comments')->whereNotNull('body')->orderBy('id')->chunkById(200, function ($rows) {
                foreach ($rows as $r) {
                    try {
                        Crypt::decryptString($r->body);

                        continue; // already encrypted
                    } catch (\Throwable) {
                    }
                    DB::table('crm_task_comments')->where('id', $r->id)->update(['body' => Crypt::encryptString($r->body)]);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('crm_task_comments')) {
            DB::table('crm_task_comments')->whereNotNull('body')->orderBy('id')->chunkById(200, function ($rows) {
                foreach ($rows as $r) {
                    try {
                        DB::table('crm_task_comments')->where('id', $r->id)->update(['body' => Crypt::decryptString($r->body)]);
                    } catch (\Throwable) {
                    }
                }
            });
        }
        foreach (['officer_kpi_targets', 'officer_daily_reports', 'team_announcement_reads', 'team_announcements', 'team_flags', 'team_messages', 'team_members', 'team_conversations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
