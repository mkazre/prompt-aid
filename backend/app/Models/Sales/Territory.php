<?php

namespace App\Models\Sales;

use App\Models\Accounting\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A sales area: the provinces it covers, the reps who work it and the manager who runs it. */
class Territory extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'sales_territories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['provinces' => 'array', 'is_active' => 'boolean'];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'sales_territory_user', 'territory_id', 'user_id');
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Contact::class, 'territory_id');
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'territory_id');
    }

    /** id => name of active territories. */
    public static function options(): array
    {
        return static::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** The active territory covering a province (first by name if two overlap). */
    public static function forProvince(?string $province): ?self
    {
        if (! $province) {
            return null;
        }

        return static::query()->where('is_active', true)->orderBy('name')->get()
            ->first(fn (self $t) => in_array($province, (array) $t->provinces, true));
    }
}
