<?php

namespace App\Models\Crm;

use App\Models\Accounting\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A business we want to win (practice, pharmacy, corporate, scheme…) — moves across the board until won or lost. */
class Lead extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'crm_leads';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (self $l) {
            $l->reference ??= self::nextReference();
            $l->status_id ??= LeadStatus::firstId();
        });
    }

    protected function casts(): array
    {
        return ['value' => 'float', 'is_lost' => 'boolean', 'is_junk' => 'boolean', 'converted_at' => 'datetime', 'last_contacted_at' => 'datetime', 'consent_at' => 'datetime', 'position' => 'integer'];
    }

    public static function nextReference(): string
    {
        $n = (int) self::query()->max('id') + 1;
        do {
            $ref = 'LD-'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT);
        } while (self::query()->where('reference', $ref)->exists());

        return $ref;
    }

    /** Still being worked: not won, lost or junk. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('contact_id')->where('is_lost', false)->where('is_junk', false);
    }

    public function isOpen(): bool
    {
        return ! $this->contact_id && ! $this->is_lost && ! $this->is_junk;
    }

    public function stateLabel(): string
    {
        return $this->contact_id ? 'Won' : ($this->is_junk ? 'Junk' : ($this->is_lost ? 'Lost' : ($this->status?->name ?? 'Open')));
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LeadStatus::class, 'status_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'source_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function department(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function campaign(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\Marketing\Campaign::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Sales\Agent::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'subject_id')->where('subject_type', 'lead')->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class, 'subject_id')->where('subject_type', 'lead');
    }

    public function label(): string
    {
        return $this->company ? $this->company.' ('.$this->name.')' : $this->name;
    }
}
