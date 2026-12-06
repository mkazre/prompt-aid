<?php

namespace App\Models\Sales;

use App\Models\Crm\Item;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceBookEntry extends Model
{
    protected $table = 'sales_price_book_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unit_price' => 'float', 'max_discount' => 'float', 'is_active' => 'boolean'];
    }

    public function priceBook(): BelongsTo
    {
        return $this->belongsTo(PriceBook::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
