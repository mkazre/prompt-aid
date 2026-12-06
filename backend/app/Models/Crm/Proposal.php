<?php

namespace App\Models\Crm;

use App\Models\Accounting\Contact;
use App\Models\Accounting\Estimate;
use App\Models\Accounting\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A sales proposal to a lead or customer: accepted (and signed) online, then turned into a quote or invoice. */
class Proposal extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'crm_proposals';

    protected $guarded = ['id'];

    /** Signature images are large; the signer, time and IP are audited instead. */
    protected array $auditIgnore = ['signature'];

    public const STATUSES = ['draft' => 'Draft', 'sent' => 'Sent', 'viewed' => 'Viewed', 'accepted' => 'Accepted', 'declined' => 'Declined', 'expired' => 'Expired', 'void' => 'Void'];

    public const COLORS = ['draft' => 'gray', 'sent' => 'info', 'viewed' => 'warning', 'accepted' => 'success', 'declined' => 'danger', 'expired' => 'gray', 'void' => 'gray'];

    public const OPEN = ['sent', 'viewed'];

    protected static function booted(): void
    {
        static::creating(function (self $p) {
            $p->token ??= Str::random(48);
        });
    }

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'valid_until' => \App\Casts\DateOnly::class, 'sent_at' => 'datetime', 'viewed_at' => 'datetime',
            'decided_at' => 'datetime', 'subtotal' => 'float', 'vat_total' => 'float', 'total' => 'float'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ProposalLine::class)->orderBy('position');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Sales\Opportunity::class, 'opportunity_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipientName(): string
    {
        return $this->customer?->name ?? $this->lead?->company ?? $this->lead?->name ?? ($this->to_name ?: '—');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'sent', 'viewed'], true) && ! $this->estimate_id && ! $this->invoice_id;
    }

    public function isOpenForDecision(): bool
    {
        return in_array($this->status, self::OPEN, true) && (! $this->valid_until || $this->valid_until->gte(now()->startOfDay()));
    }

    public function publicUrl(): string
    {
        return route('crm.proposal.show', ['token' => $this->token]);
    }
}
