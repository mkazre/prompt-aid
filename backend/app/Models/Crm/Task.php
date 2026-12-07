<?php

namespace App\Models\Crm;

use App\Models\Accounting\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A piece of work, on a project or for a customer, assigned to one person. */
class Task extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'crm_tasks';

    protected $guarded = ['id'];

    public const STATUSES = ['todo' => 'To do', 'in_progress' => 'In progress', 'review' => 'Review', 'done' => 'Done'];

    public const STATUS_COLORS = ['todo' => '#6b7280', 'in_progress' => '#257de0', 'review' => '#d97706', 'done' => '#16a34a'];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    public const PRIORITY_COLORS = ['low' => 'gray', 'normal' => 'info', 'high' => 'warning', 'urgent' => 'danger'];

    public const ESCALATION_KINDS = ['delay' => 'Running late', 'resources' => 'Need resources (transport, budget, materials)', 'blocked' => 'Blocked by someone / something', 'other' => 'Other', 'overdue' => 'Overdue (automatic)'];

    protected function casts(): array
    {
        return ['start_date' => \App\Casts\DateOnly::class, 'due_date' => \App\Casts\DateOnly::class, 'estimate_hours' => 'float', 'is_billable' => 'boolean',
            'completed_at' => 'datetime', 'due_notified_at' => 'datetime', 'position' => 'integer',
            'escalated_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->where('status', '!=', 'done');
    }

    public function isDone(): bool
    {
        return $this->status === 'done';
    }

    public function isOverdue(): bool
    {
        return ! $this->isDone() && $this->due_date && $this->due_date->lt(now()->startOfDay());
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('id');
    }

    public function isEscalated(): bool
    {
        return $this->escalation_status === 'open';
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function loggedMinutes(): int
    {
        return (int) $this->timeEntries()->whereNull('started_at')->sum('minutes');
    }

    /** "Project · customer" for lists. */
    public function context(): string
    {
        return collect([$this->project?->name, $this->project?->customer?->name ?? $this->customer?->name, $this->department?->name])->filter()->implode(' · ');
    }
}
