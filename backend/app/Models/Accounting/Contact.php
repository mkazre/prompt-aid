<?php

namespace App\Models\Accounting;

use App\Models\User;
use App\Services\Finance\Accounts as PlatformAccounts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer or supplier in the books (may stand for a marketplace provider or a user). */
class Contact extends Model
{
    protected $table = 'acc_contacts';

    protected $guarded = ['id'];

    public const TYPES = ['customer' => 'Customer', 'supplier' => 'Supplier', 'both' => 'Customer & supplier'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_activity_at' => 'datetime', 'lat' => 'float', 'lng' => 'float'];
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    // ---------------------------------------------------------------- CRM

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function people(): HasMany
    {
        return $this->hasMany(\App\Models\Crm\Person::class, 'contact_id')->orderByDesc('is_primary')->orderBy('first_name');
    }

    public function primaryPerson(): ?\App\Models\Crm\Person
    {
        return $this->people()->where('is_active', true)->first();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(\App\Models\Crm\Activity::class, 'subject_id')->where('subject_type', 'customer')->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(\App\Models\Crm\Reminder::class, 'subject_id')->where('subject_type', 'customer');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(\App\Models\Crm\Proposal::class, 'contact_id');
    }

    /** A customer with a province but no territory falls into the territory covering that province. */
    protected static function booted(): void
    {
        static::saving(function (self $c) {
            if ($c->territory_id || ! $c->province || ! $c->isDirty('province') || ! in_array($c->type, ['customer', 'both'], true)) {
                return;
            }
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('sales_territories')) {
                    $c->territory_id = \App\Models\Sales\Territory::forProvince($c->province)?->id;
                }
            } catch (\Throwable) {
            }
        });
    }

    public function territory(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Sales\Territory::class, 'territory_id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(\App\Models\Sales\Visit::class, 'contact_id');
    }

    public function hasLocation(): bool
    {
        return $this->lat !== null && $this->lng !== null;
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(\App\Models\Sales\Opportunity::class, 'contact_id');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(\App\Models\Crm\Contract::class, 'contact_id');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(\App\Models\Crm\Project::class, 'contact_id');
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(\App\Models\Crm\Credential::class, 'contact_id');
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(\App\Models\SupportTicket::class, 'contact_id');
    }

    public function estimates(): HasMany
    {
        return $this->hasMany(Estimate::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The contact that stands for a marketplace provider (doctor, clinic, driver, pharmacy, partner) — created on first use. */
    public static function forParty(string $type, int $id): self
    {
        $c = static::query()->firstOrCreate(['party_type' => $type, 'party_id' => $id], [
            'type' => 'supplier', 'name' => PlatformAccounts::label($type, $id),
        ]);

        return $c;
    }

    public function partyLabel(): ?string
    {
        return $this->party_type ? (PlatformAccounts::TYPES[$this->party_type] ?? ucfirst($this->party_type)) : null;
    }

    public static function options(?string $kind = null): array
    {
        return static::query()->where('is_active', true)
            ->when($kind === 'customer', fn ($q) => $q->whereIn('type', ['customer', 'both']))
            ->when($kind === 'supplier', fn ($q) => $q->whereIn('type', ['supplier', 'both']))
            ->orderBy('name')->pluck('name', 'id')->all();
    }
}
