<?php

namespace App\Models\Sales;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** How a rep or agent earns commission: a % per deal type, and optionally a higher rate once the month passes its target. */
class CommissionPlan extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'sales_commission_plans';

    protected $guarded = ['id'];

    public const APPLIES = ['staff' => 'Staff reps', 'agents' => 'External agents', 'both' => 'Staff and agents'];

    protected function casts(): array
    {
        return ['rate_new' => 'float', 'rate_upsell' => 'float', 'rate_renewal' => 'float', 'accelerator_rate' => 'float',
            'accelerator_from' => 'integer', 'is_active' => 'boolean'];
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'sales_commission_members', 'plan_id', 'user_id')->withPivot('starts_on')->withTimestamps();
    }

    public function agents(): HasMany
    {
        return $this->hasMany(Agent::class, 'plan_id');
    }

    /** The plan's % for a deal type (new | upsell | renewal). */
    public function rateFor(string $type): float
    {
        return (float) match ($type) {
            'upsell' => $this->rate_upsell,
            'renewal' => $this->rate_renewal,
            default => $this->rate_new,
        };
    }

    /** Above target: the accelerator rate for new business and upsells (renewals keep their rate). Null = no accelerator. */
    public function aboveTargetRate(string $type): ?float
    {
        if ($this->accelerator_rate === null || $type === 'renewal') {
            return null;
        }

        return max((float) $this->accelerator_rate, $this->rateFor($type));
    }

    public function summary(): string
    {
        $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
        $s = 'New '.$pct($this->rate_new).' · upsell '.$pct($this->rate_upsell).' · renewal '.$pct($this->rate_renewal);

        return $this->accelerator_rate !== null ? $s.' · '.$pct($this->accelerator_rate).' above '.$this->accelerator_from.'% of target' : $s;
    }

    public static function options(?string $for = null): array
    {
        return static::query()->where('is_active', true)
            ->when($for, fn ($q) => $q->whereIn('applies_to', [$for, 'both']))
            ->orderBy('name')->pluck('name', 'id')->all();
    }
}
