<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One employee's review in a cycle: self-assessment → manager → HR calibration → completed (employee acknowledges). */
class Review extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_reviews';

    protected $guarded = ['id'];

    public const STATUSES = ['self' => 'Self-assessment', 'manager' => 'Manager review', 'calibration' => 'HR calibration', 'completed' => 'Completed'];

    public const COLORS = ['self' => 'warning', 'manager' => 'warning', 'calibration' => 'info', 'completed' => 'success'];

    protected function casts(): array
    {
        return ['self_rating' => 'float', 'manager_rating' => 'float', 'final_rating' => 'float', 'self_submitted_at' => 'datetime',
            'manager_submitted_at' => 'datetime', 'finalised_at' => 'datetime', 'acknowledged_at' => 'datetime'];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'cycle_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewer_id');
    }

    public function finaliser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalised_by');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(ReviewScore::class, 'review_id');
    }
}
