<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingRecord extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_training_records';

    protected $guarded = ['id'];

    public const STATUSES = ['planned' => 'Booked', 'in_progress' => 'In progress', 'completed' => 'Completed', 'failed' => 'Not yet competent', 'cancelled' => 'Cancelled'];

    public const COLORS = ['planned' => 'info', 'in_progress' => 'warning', 'completed' => 'success', 'failed' => 'danger', 'cancelled' => 'gray'];

    protected function casts(): array
    {
        return ['start_date' => \App\Casts\DateOnly::class, 'completed_on' => \App\Casts\DateOnly::class, 'expires_on' => \App\Casts\DateOnly::class,
            'score' => 'float', 'cost' => 'float', 'self_reported' => 'boolean', 'verified_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
