<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FixedAsset extends Model
{
    use \App\Concerns\Auditable;

    public const METHODS = ['straight_line' => 'Straight line', 'reducing_balance' => 'Reducing balance', 'none' => 'Not depreciated (e.g. land)'];

    protected $table = 'acc_fixed_assets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purchase_date' => \App\Casts\DateOnly::class, 'depreciation_start' => \App\Casts\DateOnly::class, 'disposed_on' => \App\Casts\DateOnly::class,
            'cost' => 'float', 'residual_value' => 'float', 'rate_percent' => 'float', 'opening_accumulated' => 'float', 'disposal_proceeds' => 'float',
        ];
    }

    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class)->orderBy('period');
    }

    public function assetAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'asset_account_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'supplier_id');
    }

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(CostCentre::class);
    }

    /** Accumulated depreciation up to and including $period (Y-m), or all of it. */
    public function accumulated(?string $period = null): float
    {
        $q = $this->depreciations();
        if ($period) {
            $q->where('period', '<=', $period);
        }

        return round($this->opening_accumulated + (float) $q->sum('amount'), 2);
    }

    public function bookValue(?string $period = null): float
    {
        return round($this->cost - $this->accumulated($period), 2);
    }
}
