<?php

namespace App\Models\Crm;

use App\Models\Accounting\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** An agreement with a customer: signed online (ECTA electronic signature), countersigned, renewed or terminated. */
class Contract extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'crm_contracts';

    protected $guarded = ['id'];

    /** Signature images are large; the signer, time and IP are audited instead. */
    protected array $auditIgnore = ['signature'];

    public const STATUSES = ['draft' => 'Draft', 'sent' => 'Waiting for signature', 'signed' => 'Signed', 'terminated' => 'Terminated', 'void' => 'Void'];

    /** What the list shows: signed contracts become active / expiring / expired from their dates. */
    public const STATES = ['draft' => 'Draft', 'sent' => 'Waiting for signature', 'not_started' => 'Signed · starts later', 'active' => 'Active',
        'expiring' => 'Expiring soon', 'expired' => 'Expired', 'terminated' => 'Terminated', 'void' => 'Void'];

    public const STATE_COLORS = ['draft' => 'gray', 'sent' => 'info', 'not_started' => 'info', 'active' => 'success', 'expiring' => 'warning', 'expired' => 'danger', 'terminated' => 'gray', 'void' => 'gray'];

    protected static function booted(): void
    {
        static::creating(function (self $c) {
            $c->token ??= Str::random(48);
        });
    }

    protected function casts(): array
    {
        return ['start_date' => \App\Casts\DateOnly::class, 'end_date' => \App\Casts\DateOnly::class, 'terminated_on' => \App\Casts\DateOnly::class,
            'auto_renew' => 'boolean', 'value' => 'float', 'renewal_notice_days' => 'integer', 'sent_at' => 'datetime', 'signed_at' => 'datetime',
            'countersigned_at' => 'datetime', 'renewal_notified_at' => 'datetime'];
    }

    public function state(): string
    {
        if (in_array($this->status, ['draft', 'sent', 'terminated', 'void'], true)) {
            return $this->status;
        }
        $today = now()->startOfDay();
        if ($this->start_date && $this->start_date->gt($today)) {
            return 'not_started';
        }
        if ($this->end_date && $this->end_date->lt($today)) {
            return 'expired';
        }
        if ($this->end_date && $this->end_date->lte($today->copy()->addDays(max($this->renewal_notice_days, 1)))) {
            return 'expiring';
        }

        return 'active';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ContractType::class, 'type_id');
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function countersigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'countersigned_by');
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(ContractRenewal::class)->orderByDesc('id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'sent'], true);
    }

    public function publicUrl(): string
    {
        return route('crm.contract.show', ['token' => $this->token]);
    }
}
