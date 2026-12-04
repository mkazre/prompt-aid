<?php

namespace App\Models\Crm;

use App\Models\Accounting\Account;
use App\Models\Accounting\TaxRate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something we sell, ready to drop into a proposal. */
class Item extends Model
{
    protected $table = 'crm_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unit_price' => 'float', 'is_active' => 'boolean'];
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public static function options(): array
    {
        return static::query()->where('is_active', true)->orderBy('group')->orderBy('name')->get()
            ->mapWithKeys(fn (self $i) => [$i->id => $i->name.' · R '.number_format($i->unit_price, 2, '.', ' ').($i->unit ? ' / '.$i->unit : '')])->all();
    }
}
