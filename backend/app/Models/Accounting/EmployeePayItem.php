<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A recurring pay item on an employee (paid / deducted every pay period between starts_on and ends_on). */
class EmployeePayItem extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_employee_pay_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'quantity' => 'float', 'percent' => 'float', 'basis_value' => 'float',
            'starts_on' => \App\Casts\DateOnly::class, 'ends_on' => \App\Casts\DateOnly::class];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payItem(): BelongsTo
    {
        return $this->belongsTo(PayItem::class);
    }
}
