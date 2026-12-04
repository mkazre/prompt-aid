<?php

namespace App\Models\Accounting;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Prompt Aid employee on the payroll (the CRM/HR module can take these over later via user_id). */
class Employee extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_employees';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'basic_salary' => 'float', 'taxable_allowances' => 'float', 'retirement_contribution' => 'float',
            'other_deductions' => 'float', 'date_of_birth' => \App\Casts\DateOnly::class, 'start_date' => \App\Casts\DateOnly::class, 'end_date' => \App\Casts\DateOnly::class,
            'uif_exempt' => 'boolean', 'is_active' => 'boolean',
            'id_number' => 'encrypted', 'tax_number' => 'encrypted', 'bank_account_number' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }
}
