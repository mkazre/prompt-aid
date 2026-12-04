<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecurringDocument extends Model
{
    protected $table = 'acc_recurring_documents';

    protected $guarded = ['id'];

    public const FREQUENCIES = ['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'yearly' => 'Yearly'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'next_run_on' => \App\Casts\DateOnly::class, 'ends_on' => \App\Casts\DateOnly::class, 'auto_approve' => 'boolean', 'is_active' => 'boolean'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function amount(): float
    {
        return round(collect($this->lines ?? [])->sum(fn ($l) => (float) ($l['quantity'] ?? 0) * (float) ($l['unit_price'] ?? 0)), 2);
    }
}
