<?php

namespace App\Models;

use App\Support\Icons\IconLibrary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A round "care" icon on the website (GPs, dentists, labs, pharmacies...).
 * Built-in rows (key set) link to their own pages; rows staff add link to `url`.
 */
class CareCategory extends Model
{
    public const CACHE_KEY = 'pa.care-categories';

    protected $fillable = ['key', 'label', 'description', 'url', 'icon', 'tone', 'color', 'image', 'sort', 'is_visible', 'in_menu'];

    protected function casts(): array
    {
        return ['is_visible' => 'boolean', 'in_menu' => 'boolean', 'sort' => 'integer'];
    }

    protected static function booted(): void
    {
        $forget = fn () => Cache::forget(self::CACHE_KEY);
        static::saved($forget);
        static::deleted($forget);
    }

    public function isBuiltIn(): bool
    {
        return filled($this->key);
    }

    public function gradient(): string
    {
        return IconLibrary::gradient($this->tone, $this->color);
    }
}
