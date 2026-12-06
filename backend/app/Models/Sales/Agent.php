<?php

namespace App\Models\Sales;

use App\Models\Accounting\Contact;
use App\Models\Crm\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An external sales agent: refers businesses through the website portal and earns commission, paid by supplier bill. */
class Agent extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'sales_agents';

    protected $guarded = ['id'];

    protected $hidden = ['portal_token'];

    public const STATUSES = ['active' => 'Active', 'inactive' => 'Inactive'];

    protected function casts(): array
    {
        return ['vat_registered' => 'boolean', 'starts_on' => \App\Casts\DateOnly::class, 'portal_token_expires_at' => 'datetime',
            'portal_invited_at' => 'datetime', 'portal_last_seen_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CommissionPlan::class, 'plan_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'agent_id');
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'agent_id');
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class, 'agent_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(CommissionPayout::class, 'agent_id');
    }

    public function label(): string
    {
        return $this->company ? $this->name.' ('.$this->company.')' : $this->name;
    }

    public function portalState(): string
    {
        if ($this->user_id) {
            return 'Has a login';
        }
        if ($this->portal_token && $this->portal_token_expires_at?->isFuture()) {
            return 'Invited';
        }

        return $this->portal_invited_at ? 'Invite expired' : 'Not invited';
    }

    public static function options(): array
    {
        return static::query()->where('status', 'active')->orderBy('name')->get()->mapWithKeys(fn (self $a) => [$a->id => $a->label()])->all();
    }
}
