<?php

namespace App\Models\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry on a lead's or customer's timeline. */
class Activity extends Model
{
    protected $table = 'crm_activities';

    protected $guarded = ['id'];

    public const KINDS = ['note' => 'Note', 'call' => 'Call', 'meeting' => 'Meeting', 'visit' => 'Site visit', 'email' => 'Email', 'system' => 'System'];

    public const ICONS = ['note' => 'heroicon-o-pencil-square', 'call' => 'heroicon-o-phone', 'meeting' => 'heroicon-o-users', 'visit' => 'heroicon-o-map-pin',
        'email' => 'heroicon-o-envelope', 'system' => 'heroicon-o-cog-6-tooth'];

    public const OUTCOMES = ['reached' => 'Spoke to them', 'voicemail' => 'Left a message', 'no_answer' => 'No answer', 'interested' => 'Interested',
        'not_interested' => 'Not interested', 'follow_up' => 'Follow up later'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
