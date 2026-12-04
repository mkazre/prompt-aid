<?php

namespace App\Models\Accounting;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    protected $table = 'acc_journal_entries';

    protected $guarded = ['id'];

    /** source_type values for marketplace postings (not model classes). */
    public const SOURCE_PLATFORM = 'platform';

    public const SOURCE_PAYOUT = 'platform_payout';

    public const SOURCE_TRANSFER = 'transfer';

    public const SOURCE_OPENING = 'opening_balances';

    public const SOURCE_DEPRECIATION = 'depreciation';

    public const SOURCE_YEAR_END = 'year_end';

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    public function scopePosted($q)
    {
        return $q->where('status', 'posted');
    }

    public function total(): float
    {
        return round((float) $this->lines->sum('debit'), 2);
    }

    public function sourceLabel(): string
    {
        return match ($this->source_type) {
            Invoice::class => 'Invoice',
            Bill::class => 'Bill',
            Payment::class => 'Payment',
            PayrollRun::class => 'Payroll',
            self::SOURCE_PLATFORM => 'Platform',
            self::SOURCE_PAYOUT => 'Provider payout',
            self::SOURCE_TRANSFER => 'Bank transfer',
            self::SOURCE_OPENING => 'Opening balances',
            self::SOURCE_DEPRECIATION => 'Depreciation',
            self::SOURCE_YEAR_END => 'Year-end close',
            CreditNote::class => 'Credit note',
            FixedAsset::class => 'Fixed asset',
            null => $this->reverses_id ? 'Reversal' : 'Manual journal',
            default => class_basename((string) $this->source_type),
        };
    }

    public function isManual(): bool
    {
        return $this->source_type === null;
    }
}
