<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryChange extends Model
{
    protected $table = 'hr_salary_history';

    protected $guarded = ['id'];

    public const REASONS = ['Starting salary' => 'Starting salary', 'Annual increase' => 'Annual increase', 'Promotion' => 'Promotion',
        'Adjustment' => 'Adjustment', 'Demotion' => 'Demotion', 'Correction' => 'Correction'];

    protected function casts(): array
    {
        return ['effective_date' => \App\Casts\DateOnly::class, 'old_amount' => 'float', 'new_amount' => 'float'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
