<?php

namespace App\Models\Sales;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A step in the sales pipeline (Qualify → … → Closed won / lost). */
class Stage extends Model
{
    protected $table = 'sales_stages';

    protected $guarded = ['id'];

    public const CATEGORIES = ['pipeline' => 'Pipeline', 'best_case' => 'Best case', 'commit' => 'Commit', 'closed' => 'Closed', 'omitted' => 'Omitted'];

    protected function casts(): array
    {
        return ['probability' => 'integer', 'is_won' => 'boolean', 'is_lost' => 'boolean', 'is_active' => 'boolean', 'sort' => 'integer'];
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    public function isClosed(): bool
    {
        return $this->is_won || $this->is_lost;
    }

    /** Active stages in order. */
    public static function ordered()
    {
        return static::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get();
    }

    public static function openOptions(): array
    {
        return static::ordered()->reject(fn (self $s) => $s->isClosed())->mapWithKeys(fn (self $s) => [$s->id => $s->name.' ('.$s->probability.'%)'])->all();
    }

    public static function wonId(): ?int
    {
        return static::query()->where('is_won', true)->where('is_active', true)->orderBy('sort')->value('id');
    }

    public static function lostId(): ?int
    {
        return static::query()->where('is_lost', true)->where('is_active', true)->orderBy('sort')->value('id');
    }

    public static function firstOpenId(): ?int
    {
        return static::ordered()->first(fn (self $s) => ! $s->isClosed())?->id;
    }
}
