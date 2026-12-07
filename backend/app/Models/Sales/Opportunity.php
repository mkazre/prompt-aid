<?php

namespace App\Models\Sales;

use App\Models\Accounting\Contact;
use App\Models\Crm\Activity;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadSource;
use App\Models\Crm\Proposal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A deal we are working on with a customer: value, stage, probability and expected close date. */
class Opportunity extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'sales_opportunities';

    protected $guarded = ['id'];

    public const TYPES = ['new' => 'New business', 'upsell' => 'Upsell / more sites', 'renewal' => 'Renewal'];

    public const STATUSES = ['open' => 'Open', 'won' => 'Won', 'lost' => 'Lost'];

    public const APPROVALS = ['none' => 'Not needed', 'needed' => 'Approval needed', 'pending' => 'Waiting for approval', 'approved' => 'Discount approved', 'rejected' => 'Discount rejected'];

    public const LOST_REASONS = ['Chose a competitor', 'Too expensive', 'No budget now', 'Not the right fit', 'No decision / went quiet', 'Timing: maybe later'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'probability' => 'integer', 'close_date' => \App\Casts\DateOnly::class, 'closed_at' => 'datetime', 'stage_changed_at' => 'datetime',
            'last_activity_at' => 'datetime', 'max_discount' => 'float', 'approved_discount' => 'float'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'source_id');
    }

    public function priceBook(): BelongsTo
    {
        return $this->belongsTo(PriceBook::class);
    }

    public function campaign(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\Marketing\Campaign::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function territory(): BelongsTo
    {
        return $this->belongsTo(Territory::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class)->orderByDesc('planned_at');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OpportunityLine::class)->orderBy('position')->orderBy('id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(StageHistory::class)->orderByDesc('id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class)->orderByDesc('id');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'opportunity_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'subject_id')->where('subject_type', 'opportunity')->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->where('status', 'open');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** Amount × probability (excl. VAT). */
    public function weighted(): float
    {
        return round($this->amount * $this->probability / 100, 2);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->close_date && $this->close_date->lt(now()->startOfDay());
    }

    /** Days in the current stage. */
    public function daysInStage(): int
    {
        return (int) ($this->stage_changed_at ?? $this->created_at)?->startOfDay()->diffInDays(now()->startOfDay());
    }

    public function label(): string
    {
        return trim(($this->number ? $this->number.' · ' : '').$this->name);
    }
}
