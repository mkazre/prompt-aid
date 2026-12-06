<?php

namespace App\Models\Sales;

use App\Models\Crm\Item;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpportunityLine extends Model
{
    protected $table = 'sales_opportunity_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'list_price' => 'float', 'discount_percent' => 'float', 'line_total' => 'float'];
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
