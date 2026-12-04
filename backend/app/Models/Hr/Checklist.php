<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One person's onboarding or offboarding: the tasks copied from a template, each with a due date and owner. */
class Checklist extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_checklists';

    protected $guarded = ['id'];

    public const STATUSES = ['open' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

    public const COLORS = ['open' => 'warning', 'completed' => 'success', 'cancelled' => 'gray'];

    /** Who does a task. "it" tasks are handled by HR / admin. */
    public const ASSIGNEES = ['hr' => 'HR', 'manager' => 'Manager', 'employee' => 'Employee', 'it' => 'IT / admin'];

    protected function casts(): array
    {
        return ['anchor_date' => \App\Casts\DateOnly::class, 'completed_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ChecklistTemplate::class, 'template_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ChecklistTask::class, 'checklist_id')->orderBy('sort')->orderBy('id');
    }

    /** @return array{done:int,total:int,overdue:int} */
    public function progress(): array
    {
        $tasks = $this->relationLoaded('tasks') ? $this->tasks : $this->tasks()->get();

        return ['done' => $tasks->whereNotNull('done_at')->count(), 'total' => $tasks->count(),
            'overdue' => $tasks->filter(fn ($t) => $t->isOverdue())->count()];
    }
}
