<?php

namespace App\Models\Marketing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One marketing email to one person: delivery, opens, clicks and unsubscribe. */
class Message extends Model
{
    protected $table = 'mkt_messages';

    protected $guarded = ['id'];

    public const TYPES = ['lead' => 'Lead', 'person' => 'Customer contact', 'subscriber' => 'Newsletter'];

    public const STATUS_COLORS = ['queued' => 'gray', 'sent' => 'success', 'failed' => 'danger', 'skipped' => 'warning'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'opened_at' => 'datetime', 'clicked_at' => 'datetime', 'unsubscribed_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function linkClicks(): HasMany
    {
        return $this->hasMany(Click::class);
    }
}
