<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A manual change to a leave balance: opening balance on take-on, a correction, or leave paid out. */
class LeaveAdjustment extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_leave_adjustments';

    protected $guarded = ['id'];

    public const KINDS = ['opening' => 'Opening balance', 'adjustment' => 'Adjustment', 'payout' => 'Paid out', 'forfeit' => 'Forfeited'];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'days' => 'float'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
