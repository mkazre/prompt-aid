<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YearEnd extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_year_ends';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => \App\Casts\DateOnly::class, 'ends_on' => \App\Casts\DateOnly::class, 'closed_at' => 'datetime', 'net_profit' => 'float'];
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'closed_by');
    }
}
