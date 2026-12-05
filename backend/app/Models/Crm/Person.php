<?php

namespace App\Models\Crm;

use App\Models\Accounting\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone at a customer: owner, practice manager, finance contact… */
class Person extends Model
{
    protected $table = 'crm_people';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'gets_invoices' => 'boolean', 'gets_contracts' => 'boolean', 'is_active' => 'boolean',
            'portal_enabled' => 'boolean', 'portal_token_expires_at' => 'datetime', 'portal_invited_at' => 'datetime', 'portal_last_seen_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Sees invoices and the statement in the business portal. */
    public function seesFinance(): bool
    {
        return $this->is_primary || $this->gets_invoices;
    }

    public function portalState(): string
    {
        return match (true) {
            ! $this->portal_enabled => 'none',
            $this->user_id !== null => 'active',
            default => 'invited',
        };
    }

    public function getNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
