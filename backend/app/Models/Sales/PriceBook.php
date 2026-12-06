<?php

namespace App\Models\Sales;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A price list: e.g. Standard, Pharmacy pricing, Corporate. Products not in it sell at their catalogue price. */
class PriceBook extends Model
{
    protected $table = 'sales_price_books';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Only one default book.
        static::saved(function (self $b) {
            if ($b->is_default) {
                static::query()->whereKeyNot($b->id)->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PriceBookEntry::class);
    }

    public static function options(): array
    {
        return static::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all();
    }

    /** The book for a kind of customer, else the default one. */
    public static function forSegment(?string $segment): ?self
    {
        return ($segment ? static::query()->where('is_active', true)->where('segment', $segment)->orderBy('id')->first() : null)
            ?? static::query()->where('is_active', true)->where('is_default', true)->orderBy('id')->first()
            ?? static::query()->where('is_active', true)->orderBy('id')->first();
    }
}
