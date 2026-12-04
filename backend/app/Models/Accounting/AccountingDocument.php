<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Shared behaviour of invoices and bills. */
trait AccountingDocument
{
    public const STATUSES = ['draft' => 'Draft', 'approved' => 'Awaiting payment', 'partial' => 'Part paid', 'paid' => 'Paid', 'void' => 'Void'];

    protected function casts(): array
    {
        return [
            'date' => \App\Casts\DateOnly::class, 'due_date' => \App\Casts\DateOnly::class,
            'subtotal' => 'float', 'vat_total' => 'float', 'total' => 'float', 'amount_paid' => 'float', 'amount_credited' => 'float', 'emailed_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function allocations(): MorphMany
    {
        return $this->morphMany(PaymentAllocation::class, 'document');
    }

    public function balanceDue(): float
    {
        return round($this->total - $this->amount_paid - (float) $this->amount_credited, 2);
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['approved', 'partial'], true) && $this->due_date->lt(now()->startOfDay());
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['approved', 'partial'], true);
    }

    /** Credit notes / write-offs applied to this document (only credit notes that are still valid). */
    public function creditAllocations(): MorphMany
    {
        return $this->morphMany(CreditAllocation::class, 'document');
    }

    /** Re-derive amount paid, amount credited + status from posted payments and valid credit notes. */
    public function refreshPaymentStatus(): void
    {
        if (in_array($this->status, ['draft', 'void'], true)) {
            return;
        }
        $paid = round((float) $this->allocations()->whereHas('payment', fn ($p) => $p->where('status', 'posted'))->sum('amount'), 2);
        $credited = round((float) $this->creditAllocations()->whereHas('creditNote', fn ($c) => $c->whereIn('status', ['open', 'applied']))->sum('amount'), 2);
        $settled = $paid + $credited;
        $this->update([
            'amount_paid' => $paid,
            'amount_credited' => $credited,
            'status' => $settled <= 0 ? 'approved' : ($settled + 0.004 >= $this->total ? 'paid' : 'partial'),
        ]);
    }
}
