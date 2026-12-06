<?php

namespace App\Models\Sales;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A rep's call for the month (what they expect to win) and the manager's adjusted figure. */
class ForecastCall extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'sales_forecast_calls';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['month' => \App\Casts\DateOnly::class, 'amount' => 'float', 'manager_amount' => 'float', 'submitted_at' => 'datetime', 'adjusted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function adjuster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }
}
