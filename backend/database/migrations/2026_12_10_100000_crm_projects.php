<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** CRM release B: customer projects, milestones, tasks and time tracking (billed through Accounting). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_projects')) {
            Schema::create('crm_projects', function (Blueprint $table) {
                $table->id();
                $table->string('number', 20)->nullable()->unique();
                $table->string('name');
                $table->foreignId('contact_id')->constrained('acc_contacts')->restrictOnDelete();
                $table->foreignId('proposal_id')->nullable()->constrained('crm_proposals')->nullOnDelete();
                $table->foreignId('contract_id')->nullable()->constrained('crm_contracts')->nullOnDelete();
                $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 15)->default('not_started'); // not_started | in_progress | on_hold | completed | cancelled
                $table->date('start_date')->nullable();
                $table->date('due_date')->nullable();
                $table->string('billing_type', 12)->default('hourly'); // hourly | fixed | none
                $table->decimal('fixed_price', 14, 2)->nullable();
                $table->decimal('hourly_rate', 10, 2)->nullable();
                $table->decimal('budget_hours', 10, 2)->nullable();
                $table->foreignId('account_id')->nullable()->constrained('acc_accounts')->nullOnDelete(); // income account for invoices
                $table->text('description')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['status', 'due_date']);
            });
        }
        if (! Schema::hasTable('crm_project_members')) {
            Schema::create('crm_project_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('project_id')->constrained('crm_projects')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['project_id', 'user_id']);
            });
        }
        if (! Schema::hasTable('crm_milestones')) {
            Schema::create('crm_milestones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('project_id')->constrained('crm_projects')->cascadeOnDelete();
                $table->string('name');
                $table->date('due_date')->nullable();
                $table->decimal('amount', 14, 2)->nullable(); // fixed-price projects: billed when reached
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamp('completed_at')->nullable();
                $table->foreignId('invoice_id')->nullable()->constrained('acc_invoices')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('crm_tasks')) {
            Schema::create('crm_tasks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('project_id')->nullable()->constrained('crm_projects')->cascadeOnDelete();
                $table->foreignId('milestone_id')->nullable()->constrained('crm_milestones')->nullOnDelete();
                $table->foreignId('contact_id')->nullable()->constrained('acc_contacts')->nullOnDelete(); // a task for a customer without a project
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('status', 12)->default('todo'); // todo | in_progress | review | done
                $table->string('priority', 8)->default('normal'); // low | normal | high | urgent
                $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
                $table->date('start_date')->nullable();
                $table->date('due_date')->nullable();
                $table->decimal('estimate_hours', 8, 2)->nullable();
                $table->boolean('is_billable')->default(true);
                $table->unsignedInteger('position')->default(0);
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('due_notified_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['assignee_id', 'status']);
                $table->index(['status', 'due_date']);
            });
        }
        if (! Schema::hasTable('crm_time_entries')) {
            Schema::create('crm_time_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('project_id')->constrained('crm_projects')->cascadeOnDelete();
                $table->foreignId('task_id')->nullable()->constrained('crm_tasks')->nullOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('date');
                $table->unsignedInteger('minutes')->default(0);
                $table->string('note')->nullable();
                $table->boolean('is_billable')->default(true);
                $table->decimal('hourly_rate', 10, 2)->nullable(); // rate when logged
                $table->timestamp('started_at')->nullable(); // running timer
                $table->foreignId('invoice_id')->nullable()->constrained('acc_invoices')->nullOnDelete();
                $table->timestamps();
                $table->index(['project_id', 'invoice_id']);
                $table->index(['user_id', 'date']);
            });
        }
        Schema::table('acc_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('acc_settings', 'project_prefix')) {
                $table->string('project_prefix', 10)->default('PRJ-');
                $table->decimal('default_hourly_rate', 10, 2)->default(850);
            }
        });
    }

    public function down(): void
    {
        foreach (['crm_time_entries', 'crm_tasks', 'crm_milestones', 'crm_project_members', 'crm_projects'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('acc_settings', function (Blueprint $table) {
            foreach (['project_prefix', 'default_hourly_rate'] as $c) {
                if (Schema::hasColumn('acc_settings', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
