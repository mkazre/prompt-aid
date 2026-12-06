<?php

namespace App\Models\Sales;

use App\Models\Accounting\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A field visit to a customer: planned, checked in on site (GPS), then checked out with the outcome. */
class Visit extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'sales_visits';

    protected $guarded = ['id'];

    public const STATUSES = ['planned' => 'Planned', 'in_progress' => 'On site', 'completed' => 'Done', 'cancelled' => 'Cancelled', 'missed' => 'Missed'];

    public const STATUS_COLORS = ['planned' => 'info', 'in_progress' => 'warning', 'completed' => 'success', 'cancelled' => 'gray', 'missed' => 'danger'];

    public const OUTCOMES = ['positive' => 'Went well', 'follow_up' => 'Follow up needed', 'demo' => 'Gave a demo', 'signed' => 'Signed / ordered',
        'not_available' => 'Decision-maker not there', 'not_interested' => 'Not interested'];

    public const PURPOSES = ['Introduction', 'Product demo', 'Follow up on proposal', 'Training', 'Account review', 'Collect documents', 'Relationship visit'];

    protected function casts(): array
    {
        return ['planned_at' => 'datetime', 'checked_in_at' => 'datetime', 'checked_out_at' => 'datetime', 'off_site' => 'boolean',
            'check_in_lat' => 'float', 'check_in_lng' => 'float', 'check_out_lat' => 'float', 'check_out_lng' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    /** Planned for an earlier day and never started. */
    public function isMissed(): bool
    {
        return $this->status === 'planned' && $this->planned_at && $this->planned_at->lt(now()->startOfDay());
    }

    /** Status as shown: a planned visit from an earlier day reads "Missed". */
    public function displayStatus(): string
    {
        return $this->isMissed() ? 'missed' : $this->status;
    }

    public function scopeMissed(Builder $q): Builder
    {
        return $q->where('status', 'planned')->where('planned_at', '<', now()->startOfDay());
    }

    /** Minutes between check-in and check-out. */
    public function minutesOnSite(): ?int
    {
        return $this->checked_in_at && $this->checked_out_at ? (int) $this->checked_in_at->diffInMinutes($this->checked_out_at) : null;
    }
}
