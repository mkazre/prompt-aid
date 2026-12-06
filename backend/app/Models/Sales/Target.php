<?php

namespace App\Models\Sales;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A month's sales target for one rep, or for the whole team (no rep), optionally per territory. */
class Target extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'sales_targets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['month' => \App\Casts\DateOnly::class, 'amount' => 'float', 'deals' => 'integer', 'visits' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function territory(): BelongsTo
    {
        return $this->belongsTo(Territory::class);
    }

    public function whoLabel(): string
    {
        return ($this->user?->name ?? 'Whole team').($this->territory ? ' · '.$this->territory->name : '');
    }
}
