<?php

namespace App\Models\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A business-development department (workspace): its officers, its types of business and its pipeline. */
class Department extends Model
{
    protected $table = 'crm_departments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['segments' => 'array', 'handles_onboarding' => 'boolean', 'is_active' => 'boolean'];
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'crm_department_members')->withTimestamps();
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public static function options(bool $activeOnly = true): array
    {
        return static::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all();
    }

    /** The active department whose types of business include this one. */
    public static function forSegment(?string $segment): ?int
    {
        if (! $segment) {
            return null;
        }
        foreach (static::query()->where('is_active', true)->orderBy('sort')->get() as $d) {
            if (in_array($segment, $d->segments ?? [], true)) {
                return $d->id;
            }
        }

        return null;
    }

    public static function onboardingId(): ?int
    {
        return static::query()->where('is_active', true)->where('handles_onboarding', true)->orderBy('sort')->value('id');
    }
}
