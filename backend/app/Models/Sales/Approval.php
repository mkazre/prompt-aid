<?php

namespace App\Models\Sales;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request to approve a discount above the rep's limit. */
class Approval extends Model
{
    protected $table = 'sales_approvals';

    protected $guarded = ['id'];

    public const STATUSES = ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'];

    public const LEVELS = ['manager' => 'Sales manager', 'admin' => 'Sales admin'];

    protected function casts(): array
    {
        return ['discount' => 'float', 'amount' => 'float', 'decided_at' => 'datetime'];
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
