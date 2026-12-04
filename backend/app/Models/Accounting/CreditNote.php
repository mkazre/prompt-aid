<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Customer credit note (reduces what a customer owes) or supplier credit note (reduces what Prompt Aid owes). */
class CreditNote extends Model
{
    use \App\Concerns\Auditable;

    public const STATUSES = ['draft' => 'Draft', 'open' => 'Open (credit available)', 'applied' => 'Fully used', 'void' => 'Void'];

    protected $table = 'acc_credit_notes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => \App\Casts\DateOnly::class, 'emailed_at' => 'datetime', 'is_write_off' => 'boolean',
            'subtotal' => 'float', 'vat_total' => 'float', 'total' => 'float', 'amount_used' => 'float',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CreditNoteLine::class)->orderBy('position');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(CreditAllocation::class);
    }

    public function isCustomer(): bool
    {
        return $this->kind === 'customer';
    }

    public function remaining(): float
    {
        return round($this->total - $this->amount_used, 2);
    }

    /** Amount used = applications to documents + refunds whose payment is still posted. */
    public function refreshUsage(): void
    {
        if (in_array($this->status, ['draft', 'void'], true)) {
            return;
        }
        $used = round((float) $this->allocations()->where(fn ($q) => $q->whereNull('payment_id')
            ->orWhereHas('payment', fn ($p) => $p->where('status', 'posted')))->sum('amount'), 2);
        $this->update(['amount_used' => $used, 'status' => $used + 0.004 >= $this->total ? 'applied' : 'open']);
    }
}
