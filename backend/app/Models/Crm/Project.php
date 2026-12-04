<?php

namespace App\Models\Crm;

use App\Models\Accounting\Account;
use App\Models\Accounting\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Work we do for a customer: milestones, tasks and the time spent, billed hourly or at a fixed price. */
class Project extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'crm_projects';

    protected $guarded = ['id'];

    public const STATUSES = ['not_started' => 'Not started', 'in_progress' => 'In progress', 'on_hold' => 'On hold', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

    public const COLORS = ['not_started' => 'gray', 'in_progress' => 'info', 'on_hold' => 'warning', 'completed' => 'success', 'cancelled' => 'gray'];

    public const OPEN = ['not_started', 'in_progress', 'on_hold'];

    public const BILLING = ['hourly' => 'Hourly (bill the time logged)', 'fixed' => 'Fixed price (bill by milestone)', 'none' => 'Not billed'];

    protected function casts(): array
    {
        return ['start_date' => \App\Casts\DateOnly::class, 'due_date' => \App\Casts\DateOnly::class, 'fixed_price' => 'float', 'hourly_rate' => 'float',
            'budget_hours' => 'float', 'completed_at' => 'datetime'];
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', self::OPEN);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_date && $this->due_date->lt(now()->startOfDay());
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'crm_project_members', 'project_id', 'user_id')->withTimestamps();
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderBy('sort')->orderBy('due_date')->orderBy('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /** Staff who may work on it: the owner and the members. */
    public function isTeamMember(?User $u): bool
    {
        return $u && ($this->owner_id === $u->id || $this->members()->whereKey($u->id)->exists());
    }

    public function rate(): float
    {
        return (float) ($this->hourly_rate ?? \App\Models\Accounting\AccountingSetting::current()->default_hourly_rate ?? 0);
    }
}
