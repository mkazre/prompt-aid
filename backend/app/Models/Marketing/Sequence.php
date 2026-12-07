<?php

namespace App\Models\Marketing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Automatic follow-up emails to a lead, a set number of days apart. Stops when staff speak to them, they convert, drop out or unsubscribe. */
class Sequence extends Model
{
    protected $table = 'mkt_sequences';

    protected $guarded = ['id'];

    public const TRIGGERS = ['manual' => 'Staff add leads', 'new_lead' => 'Every new lead that matches'];

    protected function casts(): array
    {
        return ['trigger_rules' => 'array', 'is_active' => 'boolean'];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(SequenceStep::class)->orderBy('position');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public static function options(bool $activeOnly = true): array
    {
        return static::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('name')->pluck('name', 'id')->all();
    }
}
