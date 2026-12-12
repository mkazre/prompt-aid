<?php

namespace App\Models\Team;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A report that a chat message is inappropriate or breaks the messaging policy. */
class Flag extends Model
{
    protected $table = 'team_flags';

    protected $guarded = ['id'];

    public const REASONS = [
        'patient_data' => 'Contains patient health information or personal data',
        'inappropriate' => 'Inappropriate or offensive',
        'harassment' => 'Harassment or bullying',
        'not_work' => 'Not work-related / misuse of the channel',
        'other' => 'Something else',
    ];

    public const STATUSES = ['open' => 'Open', 'actioned' => 'Action taken', 'dismissed' => 'Dismissed'];

    public const COLORS = ['open' => 'danger', 'actioned' => 'success', 'dismissed' => 'gray'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
