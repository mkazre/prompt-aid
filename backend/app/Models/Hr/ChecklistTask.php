<?php

namespace App\Models\Hr;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChecklistTask extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_checklist_tasks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_date' => \App\Casts\DateOnly::class, 'done_at' => 'datetime', 'requires_upload' => 'boolean', 'sort' => 'integer'];
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(Checklist::class, 'checklist_id');
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function isOverdue(): bool
    {
        return ! $this->done_at && $this->due_date && $this->due_date->lt(now()->startOfDay());
    }
}
