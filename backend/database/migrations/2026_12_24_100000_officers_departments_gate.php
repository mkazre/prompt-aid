<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Officers release A: departments (seven workspaces with their own pipelines), task discussions and escalation,
 * and the locked two-stage provider verification gate (stage 1 intake by an officer, stage 2 verification by a
 * different, authorised person before anything goes live).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_departments')) {
            Schema::create('crm_departments', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80)->unique();
                $table->string('description')->nullable();
                $table->json('segments')->nullable(); // types of business whose leads land here
                $table->string('color', 9)->default('#257de0');
                $table->foreignId('head_id')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('handles_onboarding')->default(false); // sees the provider verification queue
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();
            });
            $now = now();
            $rows = [
                ['Healthcare Partnerships', 'Doctors, practices, clinics, hospitals and allied health', ['practice', 'clinic', 'hospital', 'allied'], '#257de0', false],
                ['Pharmacy Partnerships', 'Pharmacies', ['pharmacy'], '#16a34a', false],
                ['Radiology Partnerships', 'Radiology practices and imaging centres', ['radiology'], '#7c3aed', false],
                ['Laboratory Partnerships', 'Pathology and medical laboratories', ['lab'], '#0891b2', false],
                ['Patient Acquisition & Marketing', 'Patient campaigns, corporates and community outreach', ['corporate', 'scheme'], '#d97706', false],
                ['Provider Onboarding & Support', 'Provider applications, documents and go-live support', [], '#D0211C', true],
                ['Administration & Operations', 'Administration, transport, partners and suppliers', ['transport', 'partner', 'other'], '#6b7280', false],
            ];
            foreach ($rows as $i => [$name, $desc, $segs, $color, $onb]) {
                DB::table('crm_departments')->insert(['name' => $name, 'description' => $desc, 'segments' => json_encode($segs), 'color' => $color,
                    'handles_onboarding' => $onb, 'is_active' => true, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        if (! Schema::hasTable('crm_department_members')) {
            Schema::create('crm_department_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('department_id')->constrained('crm_departments')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['department_id', 'user_id']);
            });
        }
        if (Schema::hasTable('crm_leads') && ! Schema::hasColumn('crm_leads', 'department_id')) {
            Schema::table('crm_leads', function (Blueprint $table) {
                $table->foreignId('department_id')->nullable()->constrained('crm_departments')->nullOnDelete();
            });
        }
        if (Schema::hasTable('crm_tasks') && ! Schema::hasColumn('crm_tasks', 'department_id')) {
            Schema::table('crm_tasks', function (Blueprint $table) {
                $table->foreignId('department_id')->nullable()->constrained('crm_departments')->nullOnDelete();
                $table->string('escalation_status', 10)->nullable(); // open | resolved
                $table->string('escalation_kind', 12)->nullable(); // delay | resources | blocked | other | overdue
                $table->text('escalation_reason')->nullable();
                $table->foreignId('escalated_by')->nullable()->constrained('users')->nullOnDelete(); // null = automatic (overdue)
                $table->timestamp('escalated_at')->nullable();
                $table->text('escalation_response')->nullable();
                $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('resolved_at')->nullable();
                $table->index('escalation_status');
            });
        }
        if (! Schema::hasTable('crm_task_comments')) {
            Schema::create('crm_task_comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('task_id')->constrained('crm_tasks')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // null = system note
                $table->text('body')->nullable();
                $table->string('file_path')->nullable();
                $table->string('original_name')->nullable();
                $table->timestamps();
                $table->index(['task_id', 'id']);
            });
        }
        if (Schema::hasTable('provider_applications') && ! Schema::hasColumn('provider_applications', 'intake_at')) {
            Schema::table('provider_applications', function (Blueprint $table) {
                $table->foreignId('department_id')->nullable()->constrained('crm_departments')->nullOnDelete();
                $table->foreignId('recruited_by')->nullable()->constrained('users')->nullOnDelete(); // the officer who brought them in
                // Stage 1: application & document intake.
                $table->json('intake_checklist')->nullable();
                $table->text('intake_notes')->nullable();
                $table->foreignId('intake_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('intake_at')->nullable();
                // Stage 2: compliance verification & lock release.
                $table->json('verification_checks')->nullable();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->text('sent_back_reason')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('provider_applications', 'intake_at')) {
            Schema::table('provider_applications', function (Blueprint $table) {
                foreach (['department_id', 'recruited_by', 'intake_by', 'verified_by'] as $c) {
                    $table->dropConstrainedForeignId($c);
                }
                $table->dropColumn(['intake_checklist', 'intake_notes', 'intake_at', 'verification_checks', 'verified_at', 'sent_back_reason']);
            });
        }
        Schema::dropIfExists('crm_task_comments');
        if (Schema::hasColumn('crm_tasks', 'department_id')) {
            Schema::table('crm_tasks', function (Blueprint $table) {
                foreach (['department_id', 'escalated_by', 'resolved_by'] as $c) {
                    $table->dropConstrainedForeignId($c);
                }
                $table->dropIndex(['escalation_status']);
                $table->dropColumn(['escalation_status', 'escalation_kind', 'escalation_reason', 'escalated_at', 'escalation_response', 'resolved_at']);
            });
        }
        if (Schema::hasColumn('crm_leads', 'department_id')) {
            Schema::table('crm_leads', function (Blueprint $table) {
                $table->dropConstrainedForeignId('department_id');
            });
        }
        Schema::dropIfExists('crm_department_members');
        Schema::dropIfExists('crm_departments');
    }
};
