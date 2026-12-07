<?php

namespace App\Models\Marketing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SequenceStep extends Model
{
    protected $table = 'mkt_sequence_steps';

    protected $guarded = ['id'];

    public function sequence(): BelongsTo
    {
        return $this->belongsTo(Sequence::class);
    }
}
