<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One employee's hours for one week (Monday to Sunday). Approved sheets feed the payroll. */
class Timesheet extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_timesheets';

    protected $guarded = ['id'];

    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Awaiting approval', 'approved' => 'Approved', 'rejected' => 'Sent back'];

    public const COLORS = ['draft' => 'gray', 'submitted' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];

    protected function casts(): array
    {
        return ['week_start' => \App\Casts\DateOnly::class, 'normal_hours' => 'float', 'ot15_hours' => 'float', 'ot20_hours' => 'float',
            'ph_hours' => 'float', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TimesheetEntry::class)->orderBy('date');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function totalHours(): float
    {
        return round($this->normal_hours + $this->ot15_hours + $this->ot20_hours + $this->ph_hours, 2);
    }

    public function label(): string
    {
        return 'Week of '.$this->week_start->format('j M Y');
    }
}
