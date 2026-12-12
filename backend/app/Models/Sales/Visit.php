<?php

namespace App\Models\Sales;

use App\Models\Accounting\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A field visit, planned, checked in on site (GPS) and checked out with the outcome. It is to a customer, a prospect
 * (lead), a provider being onboarded, or an outreach venue for a campaign.
 */
class Visit extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'sales_visits';

    protected $guarded = ['id'];

    public const STATUSES = ['planned' => 'Planned', 'in_progress' => 'On site', 'completed' => 'Done', 'cancelled' => 'Cancelled', 'missed' => 'Missed'];

    public const STATUS_COLORS = ['planned' => 'info', 'in_progress' => 'warning', 'completed' => 'success', 'cancelled' => 'gray', 'missed' => 'danger'];

    public const OUTCOMES = ['positive' => 'Went well', 'follow_up' => 'Follow up needed', 'demo' => 'Gave a demo', 'signed' => 'Signed / ordered',
        'not_available' => 'Decision-maker not there', 'not_interested' => 'Not interested'];

    public const KINDS = ['customer' => 'Customer', 'lead' => 'Prospect (lead)', 'provider' => 'Provider onboarding', 'outreach' => 'Outreach venue'];

    public const PURPOSES = ['Introduction', 'Product demo', 'Follow up on proposal', 'Training', 'Account review', 'Collect documents', 'Relationship visit'];

    protected function casts(): array
    {
        return ['planned_at' => 'datetime', 'checked_in_at' => 'datetime', 'checked_out_at' => 'datetime', 'off_site' => 'boolean',
            'check_in_lat' => 'float', 'check_in_lng' => 'float', 'check_out_lat' => 'float', 'check_out_lng' => 'float',
            'venue_lat' => 'float', 'venue_lng' => 'float', 'location_purged_at' => 'datetime'];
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

    public function lead(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Crm\Lead::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(\App\Models\ProviderApplication::class, 'provider_application_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Marketing\Campaign::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Field\Shift::class);
    }

    /** Who or where the visit is to. */
    public function placeName(): string
    {
        return match ($this->kind ?? 'customer') {
            'lead' => $this->lead?->label() ?? 'Prospect',
            'provider' => $this->application?->business_name ?? 'Provider',
            'outreach' => $this->venue_name ?: 'Outreach venue',
            default => $this->customer?->name ?? 'Customer',
        };
    }

    /** The saved location to compare a check-in with: [lat, lng] or null. */
    public function target(): ?array
    {
        $pick = fn ($lat, $lng) => $lat !== null && $lng !== null && ((float) $lat != 0.0 || (float) $lng != 0.0) ? [(float) $lat, (float) $lng] : null;

        return match ($this->kind ?? 'customer') {
            // Provider visits carry the application's lead too, so its saved location serves both.
            'lead', 'provider' => $this->lead ? $pick($this->lead->lat, $this->lead->lng) : null,
            'outreach' => $pick($this->venue_lat, $this->venue_lng),
            default => $this->customer && $this->customer->hasLocation() ? [(float) $this->customer->lat, (float) $this->customer->lng] : null,
        };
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
