<?php

namespace App\Models\Hr;

use App\Models\Accounting\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseClaimLine extends Model
{
    protected $table = 'hr_expense_claim_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'amount' => 'float', 'vat_amount' => 'float', 'distance_km' => 'float'];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'claim_id');
    }

    /** The GPS-verified field visit a transport expense was for. */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Sales\Visit::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
