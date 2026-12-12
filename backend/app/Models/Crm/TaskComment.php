<?php

namespace App\Models\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message in a task's discussion (with an optional file); user_id null = a system note (escalation, resolution). */
class TaskComment extends Model
{
    protected $table = 'crm_task_comments';

    protected $guarded = ['id'];

    /** The text is encrypted at rest (officers' messaging policy). */
    protected function casts(): array
    {
        return ['body' => 'encrypted'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
