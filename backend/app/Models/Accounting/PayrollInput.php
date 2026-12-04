<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A once-off payroll input (overtime hours, bonus, back pay, leave pay-out, hours worked…) for one pay period. */
class PayrollInput extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_payroll_inputs';

    protected $guarded = ['id'];

    public const KINDS = ['item' => 'Pay item', 'hours' => 'Hours worked (hourly staff)', 'days' => 'Days worked (daily staff)',
        'tax_override' => 'Tax per SARS directive'];

    protected function casts(): array
    {
        return ['effective_date' => \App\Casts\DateOnly::class, 'quantity' => 'float', 'amount' => 'float', 'tax_amount' => 'float'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function payItem(): BelongsTo
    {
        return $this->belongsTo(PayItem::class);
    }
}
