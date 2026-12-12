<?php

namespace App\Models\Team;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A chat message. Text and file name are encrypted at rest; the file's contents are encrypted on disk. */
class Message extends Model
{
    protected $table = 'team_messages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'original_name' => 'encrypted', 'removed_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function flags(): HasMany
    {
        return $this->hasMany(Flag::class, 'message_id');
    }

    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }
}
