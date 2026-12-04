<?php

namespace App\Models\Accounting;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankReconciliation extends Model
{
    protected $table = 'acc_bank_reconciliations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['statement_date' => \App\Casts\DateOnly::class, 'statement_balance' => 'float', 'ledger_balance' => 'float'];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'bank_account_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
