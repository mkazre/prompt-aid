<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A goal / KPI for an employee, optionally scored in a review cycle (weights add up to 100%). */
class Goal extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_goals';

    protected $guarded = ['id'];

    public const STATUSES = ['active' => 'Active', 'achieved' => 'Achieved', 'missed' => 'Not achieved', 'cancelled' => 'Cancelled'];

    public const COLORS = ['active' => 'warning', 'achieved' => 'success', 'missed' => 'danger', 'cancelled' => 'gray'];

    protected function casts(): array
    {
        return ['due_date' => \App\Casts\DateOnly::class, 'weight' => 'float', 'progress' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'cycle_id');
    }
}
