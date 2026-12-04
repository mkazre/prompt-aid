<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use App\Models\Accounting\PayslipLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Staff loan or salary advance, recovered through payroll. The balance is the principal less finalised payroll recoveries. */
class Loan extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_loans';

    protected $guarded = ['id'];

    public const KINDS = ['loan' => 'Staff loan', 'advance' => 'Salary advance'];

    public const STATUSES = ['active' => 'Active', 'settled' => 'Settled', 'written_off' => 'Written off'];

    protected function casts(): array
    {
        return ['issued_on' => \App\Casts\DateOnly::class, 'first_deduction_on' => \App\Casts\DateOnly::class,
            'principal' => 'float', 'instalment' => 'float', 'interest_rate' => 'float'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function recoveries(): HasMany
    {
        return $this->hasMany(PayslipLine::class, 'loan_id');
    }

    /** Recovered so far through finalised payroll runs (optionally excluding one run that is being recalculated). */
    public function recovered(?int $exceptRunId = null): float
    {
        return round((float) $this->recoveries()->where('category', 'deduction')
            ->whereHas('payslip.run', fn ($query) => $query->where('status', 'finalised')->when($exceptRunId, fn ($query) => $query->where('id', '!=', $exceptRunId)))
            ->sum('amount'), 2);
    }

    public function balance(?int $exceptRunId = null): float
    {
        return max(round($this->principal - $this->recovered($exceptRunId), 2), 0);
    }
}
