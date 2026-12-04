<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A change an employee asked for in self-service that HR must approve first (bank details). */
class ChangeRequest extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_change_requests';

    protected $guarded = ['id'];

    public const STATUSES = ['pending' => 'Awaiting approval', 'approved' => 'Approved', 'declined' => 'Declined'];

    protected function casts(): array
    {
        return ['changes' => 'encrypted:array', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
