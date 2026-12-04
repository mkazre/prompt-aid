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
        return ['is_active' => 'boolean'];
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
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
