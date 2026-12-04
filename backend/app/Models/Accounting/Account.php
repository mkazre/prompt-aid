<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A general-ledger account in Prompt Aid's chart of accounts. */
class Account extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_accounts';

    protected $guarded = ['id'];

    public const TYPES = ['asset' => 'Asset', 'liability' => 'Liability', 'equity' => 'Equity', 'income' => 'Income', 'expense' => 'Expense'];

    /** Subtype => [type, label]. Drives report grouping and the cash-flow statement. */
    public const SUBTYPES = [
        'bank' => ['asset', 'Bank, cash & gateway'],
        'receivable' => ['asset', 'Accounts receivable'],
        'current_asset' => ['asset', 'Current asset'],
        'fixed_asset' => ['asset', 'Fixed / non-current asset'],
        'vat_input' => ['asset', 'VAT input'],
        'payable' => ['liability', 'Accounts payable'],
        'current_liability' => ['liability', 'Current liability'],
        'vat_output' => ['liability', 'VAT output'],
        'long_term_liability' => ['liability', 'Non-current liability'],
        'equity' => ['equity', 'Equity'],
        'retained_earnings' => ['equity', 'Retained earnings'],
        'revenue' => ['income', 'Revenue'],
        'other_income' => ['income', 'Other income'],
        'cost_of_sales' => ['expense', 'Cost of sales'],
        'operating_expense' => ['expense', 'Operating expense'],
        'other_expense' => ['expense', 'Other expense'],
    ];

    /** Debit-normal types increase with debits; the rest with credits. */
    public const DEBIT_NORMAL = ['asset', 'expense'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function isDebitNormal(): bool
    {
        return in_array($this->type, self::DEBIT_NORMAL, true);
    }

    /** Account a posting rule depends on, e.g. Account::system('ar'). */
    public static function system(string $key): self
    {
        return static::query()->where('system_key', $key)->firstOrFail();
    }

    public static function systemId(string $key): ?int
    {
        $id = static::query()->where('system_key', $key)->value('id');

        return $id ? (int) $id : null;
    }

    public function scopeBank($q)
    {
        return $q->where('subtype', 'bank');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }

    /** id => "code · name" for selects. */
    public static function options(?array $types = null, bool $activeOnly = true, ?array $subtypes = null): array
    {
        return static::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->when($types, fn ($q) => $q->whereIn('type', $types))
            ->when($subtypes, fn ($q) => $q->whereIn('subtype', $subtypes))
            ->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->code.' · '.$a->name])->all();
    }
}
