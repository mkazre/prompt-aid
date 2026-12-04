<?php

namespace App\Models\Accounting;

use App\Models\Hr\Loan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayslipLine extends Model
{
    protected $table = 'acc_payslip_lines';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'rate' => 'float', 'amount' => 'float', 'taxable_amount' => 'float', 'is_irregular' => 'boolean'];
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }

    public function payItem(): BelongsTo
    {
        return $this->belongsTo(PayItem::class);
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
