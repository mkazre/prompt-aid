<?php

namespace App\Models\Team;

use App\Models\Crm\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An official notice from management to everyone, or to one department. */
class Announcement extends Model
{
    protected $table = 'team_announcements';

    protected $guarded = ['id'];

    public const PRIORITIES = ['normal' => 'Notice', 'important' => 'Important'];

    protected function casts(): array
    {
        return ['requires_ack' => 'boolean', 'published_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class, 'announcement_id');
    }
}
