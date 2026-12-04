<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll & HR release C: recruitment (vacancies, applicants, interviews, offers), onboarding / offboarding checklists,
 * performance (review cycles, goals, reviews), training (courses, records, certificates), discipline and grievances,
 * plus the HR settings (careers page, applicant retention under POPIA, warning validity).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ------------------------------------------------------------ Recruitment
        if (! Schema::hasTable('hr_vacancies')) {
            Schema::create('hr_vacancies', function (Blueprint $table) {
                $table->id();
                $table->string('reference', 20)->unique();
                $table->string('slug')->unique();
                $table->string('title');
                $table->foreignId('position_id')->nullable()->constrained('hr_positions')->nullOnDelete();
                $table->foreignId('department_id')->nullable()->constrained('hr_departments')->nullOnDelete();
                $table->foreignId('hiring_manager_id')->nullable()->constrained('acc_employees')->nullOnDelete();
                $table->string('employment_type', 20)->default('permanent');
                $table->string('location')->nullable();
                $table->unsignedSmallInteger('openings')->default(1);
                $table->decimal('salary_min', 14, 2)->nullable();
                $table->decimal('salary_max', 14, 2)->nullable();
                $table->boolean('show_salary')->default(false);
                $table->date('closing_date')->nullable();
                $table->text('description')->nullable();
                $table->text('requirements')->nullable();
                $table->boolean('is_public')->default(true);   // shown on /careers while open
                $table->boolean('ee_preference')->default(false); // "preference to EE candidates" note on the advert
                $table->string('status', 12)->default('draft'); // draft | open | on_hold | closed | filled
                $table->timestamp('published_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['status', 'is_public']);
            });
        }

        if (! Schema::hasTable('hr_applications')) {
            Schema::create('hr_applications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vacancy_id')->constrained('hr_vacancies')->cascadeOnDelete();
                $table->string('first_name');
                $table->string('last_name');
                $table->string('email');
                $table->string('phone', 40)->nullable();
                $table->text('id_number')->nullable(); // encrypted
                $table->string('location')->nullable();
                $table->string('current_employer')->nullable();
                $table->string('current_title')->nullable();
                $table->decimal('expected_salary', 14, 2)->nullable();
                $table->string('notice_period', 60)->nullable();
                $table->string('gender', 10)->nullable();
                $table->string('race', 10)->nullable();
                $table->boolean('has_disability')->default(false);
                $table->string('source', 20)->default('website'); // website | referral | agency | internal | walk_in | other
                $table->string('referred_by')->nullable();
                $table->string('cv_path')->nullable();
                $table->string('cv_name')->nullable();
                $table->text('cover_letter')->nullable();
                $table->string('stage', 12)->default('applied'); // applied | screening | interview | offer | hired | rejected | withdrawn
                $table->unsignedTinyInteger('rating')->nullable(); // 1–5 screening score
                $table->string('rejection_reason')->nullable();
                $table->text('notes')->nullable();
                $table->decimal('offer_salary', 14, 2)->nullable();
                $table->date('offer_start_date')->nullable();
                $table->timestamp('offer_sent_at')->nullable();
                $table->timestamp('offer_accepted_at')->nullable();
                $table->timestamp('popia_consent_at')->nullable();
                $table->date('retain_until')->nullable()->index(); // POPIA: personal info removed after this date (unsuccessful)
                $table->timestamp('anonymised_at')->nullable();
                $table->foreignId('employee_id')->nullable()->constrained('acc_employees')->nullOnDelete();
                $table->timestamp('stage_changed_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['vacancy_id', 'stage']);
                $table->index('email');
            });
        }

        if (! Schema::hasTable('hr_interviews')) {
            Schema::create('hr_interviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('application_id')->constrained('hr_applications')->cascadeOnDelete();
                $table->dateTime('scheduled_at');
                $table->unsignedSmallInteger('duration_min')->default(60);
                $table->string('kind', 12)->default('in_person'); // phone | video | in_person | assessment
                $table->string('location')->nullable();
                $table->foreignId('interviewer_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('panel')->nullable();
                $table->string('status', 12)->default('scheduled'); // scheduled | done | cancelled | no_show
                $table->unsignedTinyInteger('score')->nullable();
                $table->string('recommendation', 10)->nullable(); // hire | maybe | no
                $table->text('feedback')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // ------------------------------------------------------------ Onboarding / offboarding
        if (! Schema::hasTable('hr_checklist_templates')) {
            Schema::create('hr_checklist_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('kind', 12)->default('onboarding'); // onboarding | offboarding
                $table->foreignId('department_id')->nullable()->constrained('hr_departments')->nullOnDelete();
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_checklist_template_items')) {
            Schema::create('hr_checklist_template_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('template_id')->constrained('hr_checklist_templates')->cascadeOnDelete();
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('assignee', 10)->default('hr'); // hr | manager | employee | it
                $table->smallInteger('due_days')->default(0);   // relative to the start date / last day
                $table->boolean('requires_upload')->default(false);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_checklists')) {
            Schema::create('hr_checklists', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->foreignId('template_id')->nullable()->constrained('hr_checklist_templates')->nullOnDelete();
                $table->string('kind', 12)->default('onboarding');
                $table->string('title');
                $table->date('anchor_date');
                $table->string('status', 10)->default('open'); // open | completed | cancelled
                $table->timestamp('completed_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_checklist_tasks')) {
            Schema::create('hr_checklist_tasks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('checklist_id')->constrained('hr_checklists')->cascadeOnDelete();
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('assignee', 10)->default('hr');
                $table->date('due_date')->nullable();
                $table->boolean('requires_upload')->default(false);
                $table->string('file_path')->nullable();
                $table->string('file_name')->nullable();
                $table->text('note')->nullable();
                $table->timestamp('done_at')->nullable();
                $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();
                $table->index(['assignee', 'done_at']);
            });
        }

        // ------------------------------------------------------------ Performance
        if (! Schema::hasTable('hr_review_cycles')) {
            Schema::create('hr_review_cycles', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('kind', 12)->default('annual'); // annual | mid_year | quarterly | probation | project
                $table->date('period_start');
                $table->date('period_end');
                $table->boolean('self_review')->default(true);
                $table->date('self_due')->nullable();
                $table->date('manager_due')->nullable();
                $table->string('status', 12)->default('draft'); // draft | open | calibration | closed
                $table->text('instructions')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_goals')) {
            Schema::create('hr_goals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->foreignId('cycle_id')->nullable()->constrained('hr_review_cycles')->nullOnDelete();
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('measure')->nullable(); // how success is measured (KPI)
                $table->string('target')->nullable();
                $table->decimal('weight', 5, 2)->default(0); // % of the review
                $table->date('due_date')->nullable();
                $table->unsignedTinyInteger('progress')->default(0); // 0–100
                $table->string('status', 10)->default('active'); // active | achieved | missed | cancelled
                $table->text('progress_note')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_reviews')) {
            Schema::create('hr_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('cycle_id')->constrained('hr_review_cycles')->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->foreignId('reviewer_id')->nullable()->constrained('acc_employees')->nullOnDelete(); // the manager
                $table->string('status', 16)->default('self'); // self | manager | calibration | completed
                $table->decimal('self_rating', 4, 2)->nullable();
                $table->decimal('manager_rating', 4, 2)->nullable();
                $table->decimal('final_rating', 4, 2)->nullable();
                $table->text('self_comments')->nullable();
                $table->text('manager_comments')->nullable();
                $table->text('strengths')->nullable();
                $table->text('development')->nullable();
                $table->string('calibration_note')->nullable();
                $table->timestamp('self_submitted_at')->nullable();
                $table->timestamp('manager_submitted_at')->nullable();
                $table->timestamp('finalised_at')->nullable();
                $table->foreignId('finalised_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('acknowledged_at')->nullable();
                $table->text('employee_comment')->nullable();
                $table->timestamps();
                $table->unique(['cycle_id', 'employee_id']);
            });
        }

        if (! Schema::hasTable('hr_review_scores')) {
            Schema::create('hr_review_scores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('review_id')->constrained('hr_reviews')->cascadeOnDelete();
                $table->foreignId('goal_id')->constrained('hr_goals')->cascadeOnDelete();
                $table->unsignedTinyInteger('self_score')->nullable();
                $table->unsignedTinyInteger('manager_score')->nullable();
                $table->text('self_comment')->nullable();
                $table->text('manager_comment')->nullable();
                $table->timestamps();
                $table->unique(['review_id', 'goal_id']);
            });
        }

        // ------------------------------------------------------------ Training
        if (! Schema::hasTable('hr_courses')) {
            Schema::create('hr_courses', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('provider')->nullable();
                $table->string('category', 20)->default('technical'); // compliance | clinical | safety | induction | technical | soft_skills | leadership
                $table->string('delivery', 12)->default('in_person'); // in_person | online | on_the_job | blended
                $table->decimal('duration_hours', 6, 1)->nullable();
                $table->decimal('cost_per_person', 12, 2)->nullable();
                $table->unsignedSmallInteger('validity_months')->nullable(); // certificate expires after this
                $table->boolean('is_mandatory')->default(false);
                $table->foreignId('department_id')->nullable()->constrained('hr_departments')->nullOnDelete(); // mandatory for this department only
                $table->unsignedTinyInteger('nqf_level')->nullable();
                $table->string('saqa_id', 20)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_training_records')) {
            Schema::create('hr_training_records', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->foreignId('course_id')->constrained('hr_courses')->restrictOnDelete();
                $table->string('status', 12)->default('planned'); // planned | in_progress | completed | failed | cancelled
                $table->date('start_date')->nullable();
                $table->date('completed_on')->nullable();
                $table->date('expires_on')->nullable()->index();
                $table->decimal('score', 5, 1)->nullable();
                $table->decimal('cost', 12, 2)->nullable();
                $table->string('certificate_path')->nullable();
                $table->string('certificate_name')->nullable();
                $table->text('notes')->nullable();
                $table->boolean('self_reported')->default(false);
                $table->timestamp('verified_at')->nullable();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['employee_id', 'course_id']);
            });
        }

        // ------------------------------------------------------------ Discipline & grievances
        if (! Schema::hasTable('hr_disciplinary_cases')) {
            Schema::create('hr_disciplinary_cases', function (Blueprint $table) {
                $table->id();
                $table->string('reference', 20)->unique();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->string('category', 20)->default('misconduct'); // misconduct | poor_performance | incapacity | absenteeism | other
                $table->string('offence');
                $table->date('incident_date')->nullable();
                $table->text('description')->nullable();
                $table->string('reported_by')->nullable();
                $table->string('investigator')->nullable();
                $table->text('investigation_notes')->nullable();
                $table->boolean('suspended')->default(false); // precautionary suspension, on full pay
                $table->date('suspended_from')->nullable();
                $table->string('status', 12)->default('open'); // open | hearing | outcome | appeal | closed
                $table->dateTime('hearing_at')->nullable();
                $table->string('hearing_location')->nullable();
                $table->string('chairperson')->nullable();
                $table->text('charges')->nullable();
                $table->timestamp('notice_issued_at')->nullable();
                $table->string('outcome', 24)->nullable(); // counselling | verbal_warning | written_warning | final_written_warning | demotion | dismissal | not_guilty | withdrawn
                $table->date('outcome_date')->nullable();
                $table->date('warning_expires_on')->nullable();
                $table->text('outcome_notes')->nullable();
                $table->date('appeal_lodged_on')->nullable();
                $table->string('appeal_outcome', 12)->nullable(); // upheld | overturned | varied
                $table->text('appeal_notes')->nullable();
                $table->timestamp('acknowledged_at')->nullable();
                $table->text('employee_comment')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('hr_grievances')) {
            Schema::create('hr_grievances', function (Blueprint $table) {
                $table->id();
                $table->string('reference', 20)->unique();
                $table->foreignId('employee_id')->constrained('acc_employees')->cascadeOnDelete();
                $table->string('category', 20)->default('other'); // working_conditions | treatment | harassment | discrimination | pay | other
                $table->string('subject');
                $table->text('description');
                $table->foreignId('against_employee_id')->nullable()->constrained('acc_employees')->nullOnDelete();
                $table->text('desired_outcome')->nullable();
                $table->string('status', 12)->default('lodged'); // lodged | investigating | resolved | escalated | withdrawn
                $table->text('resolution')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // ------------------------------------------------------------ Settings
        Schema::table('acc_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_settings', 'careers_enabled')) {
                $table->boolean('careers_enabled')->default(true);
                $table->text('careers_intro')->nullable();
                $table->unsignedSmallInteger('applicant_retention_months')->default(12);
                $table->unsignedSmallInteger('warning_verbal_months')->default(3);
                $table->unsignedSmallInteger('warning_written_months')->default(6);
                $table->unsignedSmallInteger('warning_final_months')->default(12);
            }
        });

        try {
            \App\Services\Hr\TalentCatalogue::ensure();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function down(): void
    {
        foreach (['hr_grievances', 'hr_disciplinary_cases', 'hr_training_records', 'hr_courses', 'hr_review_scores', 'hr_reviews', 'hr_goals',
            'hr_review_cycles', 'hr_checklist_tasks', 'hr_checklists', 'hr_checklist_template_items', 'hr_checklist_templates',
            'hr_interviews', 'hr_applications', 'hr_vacancies'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('acc_settings', function (Blueprint $table) {
            foreach (['careers_enabled', 'careers_intro', 'applicant_retention_months', 'warning_verbal_months', 'warning_written_months', 'warning_final_months'] as $c) {
                if (Schema::hasColumn('acc_settings', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
