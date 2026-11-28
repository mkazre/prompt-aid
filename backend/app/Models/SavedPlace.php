<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A patient's saved place (Home / Work / custom) for shuttle booking suggestions. */
class SavedPlace extends Model
{
    public const KINDS = ['home', 'work', 'custom'];

    public const MAX_PER_USER = 20;

    protected $fillable = ['user_id', 'kind', 'label', 'address', 'lat', 'lng', 'icon'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'label' => $this->label,
            'address' => $this->address,
            'lat' => (float) $this->lat,
            'lng' => (float) $this->lng,
            'icon' => $this->icon ?: match ($this->kind) { 'home' => 'home', 'work' => 'briefcase', default => 'star' },
        ];
    }
}
