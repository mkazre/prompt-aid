<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_leave_requests';

    protected $guarded = ['id'];

    public const STATUSES = ['pending' => 'Awaiting approval', 'approved' => 'Approved', 'declined' => 'Declined', 'cancelled' => 'Cancelled'];

    public const COLORS = ['pending' => 'warning', 'approved' => 'success', 'declined' => 'danger', 'cancelled' => 'gray'];

    protected function casts(): array
    {
        return ['start_date' => \App\Casts\DateOnly::class, 'end_date' => \App\Casts\DateOnly::class, 'half_day' => 'boolean', 'days' => 'float', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function period(): string
    {
        $s = $this->start_date;
        $e = $this->end_date;

        return $s->equalTo($e) ? $s->format('D j M Y').($this->half_day ? ' (half day)' : '')
            : $s->format('j M').' – '.$e->format('j M Y');
    }
}
