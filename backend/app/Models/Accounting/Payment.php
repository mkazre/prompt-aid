<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money in or out of a bank / cash / gateway account in the books (not the marketplace `payments` table). */
class Payment extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_payments';

    protected $guarded = ['id'];

    public const METHODS = ['eft' => 'EFT', 'card' => 'Card', 'cash' => 'Cash', 'debit_order' => 'Debit order', 'gateway' => 'Payment gateway', 'other' => 'Other'];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'amount' => 'float'];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'bank_account_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
