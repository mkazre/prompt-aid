<?php

namespace App\Models\Accounting;

use App\Models\Hr\Department;
use App\Models\Hr\Dependant;
use App\Models\Hr\EmployeeDocument;
use App\Models\Hr\Loan;
use App\Models\Hr\Position;
use App\Models\Hr\SalaryChange;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

/** An employee: HR record + payroll set-up. ID, passport, tax and bank numbers are encrypted at rest. */
class Employee extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_employees';

    protected $guarded = ['id'];

    public const FREQUENCIES = ['monthly' => 'Monthly', 'fortnightly' => 'Fortnightly', 'weekly' => 'Weekly'];

    public const PERIODS_PER_YEAR = ['monthly' => 12, 'fortnightly' => 26, 'weekly' => 52];

    public const PAY_BASES = ['salary' => 'Fixed salary per pay period', 'hourly' => 'Hourly rate', 'daily' => 'Daily rate'];

    public const EMPLOYMENT_TYPES = ['permanent' => 'Permanent', 'fixed_term' => 'Fixed-term contract', 'part_time' => 'Part-time',
        'temporary' => 'Temporary', 'casual' => 'Casual', 'contractor' => 'Independent contractor (on payroll)'];

    public const RACES = ['african' => 'African', 'coloured' => 'Coloured', 'indian' => 'Indian', 'white' => 'White', 'other' => 'Other / foreign national'];

    public const GENDERS = ['female' => 'Female', 'male' => 'Male', 'other' => 'Other'];

    /** UIF / SARS reasons for termination (UI-19 codes). */
    public const TERMINATION_REASONS = [
        '02' => 'Deceased', '03' => 'Retired', '04' => 'Dismissed', '05' => 'Contract expired', '06' => 'Resigned',
        '07' => 'Constructive dismissal', '08' => 'Insolvency / liquidation', '09' => 'Maternity / adoption leave', '10' => 'Illness / medically boarded',
        '11' => 'Retrenched / staff reduction', '12' => 'Transfer to another branch', '13' => 'Absconded', '14' => 'Business closed',
        '16' => 'Voluntary severance package', '17' => 'Reduced working time', '19' => 'Commissioning parental', '20' => 'Parental leave',
    ];

    /** Set by the HR screen before saving so the salary history records why the pay changed. */
    public ?string $salaryChangeReason = null;

    public ?string $salaryChangeDate = null;

    protected static function booted(): void
    {
        static::saving(function (self $e) {
            if ($e->first_name || $e->last_name) {
                $e->name = trim(($e->preferred_name ?: $e->first_name).' '.$e->last_name) ?: $e->name;
                if (! $e->initials && $e->first_name) {
                    $e->initials = collect(preg_split('/\s+/', trim($e->first_name)))->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
                }
            }
        });
        static::created(function (self $e) {
            if ($e->rateAmount() > 0) {
                $e->salaryHistory()->create(['effective_date' => $e->start_date?->toDateString() ?? now()->toDateString(), 'pay_basis' => $e->pay_basis ?? 'salary',
                    'new_amount' => $e->rateAmount(), 'reason' => 'Starting salary', 'changed_by' => Auth::id()]);
            }
        });
        static::updated(function (self $e) {
            $col = ['salary' => 'basic_salary', 'hourly' => 'hourly_rate', 'daily' => 'daily_rate'][$e->pay_basis ?? 'salary'] ?? 'basic_salary';
            if ($e->wasChanged($col) || $e->wasChanged('pay_basis')) {
                $e->salaryHistory()->create(['effective_date' => $e->salaryChangeDate ?: now()->toDateString(), 'pay_basis' => $e->pay_basis ?? 'salary',
                    'old_amount' => $e->wasChanged('pay_basis') ? null : (float) $e->getOriginal($col), 'new_amount' => $e->rateAmount(),
                    'reason' => $e->salaryChangeReason ?: 'Adjustment', 'changed_by' => Auth::id()]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'basic_salary' => 'float', 'taxable_allowances' => 'float', 'retirement_contribution' => 'float', 'other_deductions' => 'float',
            'hourly_rate' => 'float', 'daily_rate' => 'float', 'hours_per_day' => 'float', 'days_per_week' => 'float', 'tax_directive_percent' => 'float',
            'date_of_birth' => \App\Casts\DateOnly::class, 'start_date' => \App\Casts\DateOnly::class, 'end_date' => \App\Casts\DateOnly::class,
            'group_join_date' => \App\Casts\DateOnly::class, 'probation_end' => \App\Casts\DateOnly::class, 'contract_end' => \App\Casts\DateOnly::class,
            'work_permit_expiry' => \App\Casts\DateOnly::class, 'professional_expiry' => \App\Casts\DateOnly::class,
            'uif_exempt' => 'boolean', 'is_active' => 'boolean', 'has_disability' => 'boolean', 'eti_excluded' => 'boolean', 'sdl_exempt' => 'boolean',
            'id_number' => 'encrypted', 'tax_number' => 'encrypted', 'bank_account_number' => 'encrypted', 'passport_number' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(CostCentre::class);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function payItems(): HasMany
    {
        return $this->hasMany(EmployeePayItem::class);
    }

    public function inputs(): HasMany
    {
        return $this->hasMany(PayrollInput::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    public function dependants(): HasMany
    {
        return $this->hasMany(Dependant::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    public function salaryHistory(): HasMany
    {
        return $this->hasMany(SalaryChange::class)->orderByDesc('effective_date')->orderByDesc('id');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(\App\Models\Hr\LeaveRequest::class);
    }

    public function leaveAdjustments(): HasMany
    {
        return $this->hasMany(\App\Models\Hr\LeaveAdjustment::class);
    }

    public function timesheets(): HasMany
    {
        return $this->hasMany(\App\Models\Hr\Timesheet::class);
    }

    public function expenseClaims(): HasMany
    {
        return $this->hasMany(\App\Models\Hr\ExpenseClaim::class);
    }

    public function goals(): HasMany
    {
        return $this->hasMany(\App\Models\Hr\Goal::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(\App\Models\Hr\Review::class);
    }

    public function trainingRecords(): HasMany
    {
        return $this->hasMany(\App\Models\Hr\TrainingRecord::class);
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(\App\Models\Hr\Checklist::class);
    }

    public function disciplinaryCases(): HasMany
    {
        return $this->hasMany(\App\Models\Hr\DisciplinaryCase::class);
    }

    public function grievances(): HasMany
    {
        return $this->hasMany(\App\Models\Hr\Grievance::class);
    }

    /** The employee record of whoever is signed in (self-service), if their login is linked to one. */
    public static function forUser(?User $user): ?self
    {
        if (! $user) {
            return null;
        }

        return self::query()->where('user_id', $user->id)->orderByDesc('is_active')->orderByDesc('id')->first();
    }

    public function periodsPerYear(): int
    {
        return self::PERIODS_PER_YEAR[$this->pay_frequency ?? 'monthly'] ?? 12;
    }

    /** The pay rate that defines this employee's pay (salary per period, or hourly / daily rate). */
    public function rateAmount(): float
    {
        return (float) match ($this->pay_basis ?? 'salary') {
            'hourly' => $this->hourly_rate,
            'daily' => $this->daily_rate,
            default => $this->basic_salary,
        };
    }

    /** Equivalent hourly rate (used for overtime on salaried staff): salary × periods ÷ (hours/day × days/week × 52). */
    public function hourlyRate(): float
    {
        return match ($this->pay_basis ?? 'salary') {
            'hourly' => (float) $this->hourly_rate,
            'daily' => round((float) $this->daily_rate / max((float) $this->hours_per_day, 1), 4),
            default => round((float) $this->basic_salary * $this->periodsPerYear() / max((float) $this->hours_per_day * (float) $this->days_per_week * 52, 1), 4),
        };
    }

    public function dailyRate(): float
    {
        return match ($this->pay_basis ?? 'salary') {
            'daily' => (float) $this->daily_rate,
            'hourly' => round((float) $this->hourly_rate * (float) $this->hours_per_day, 4),
            default => round((float) $this->basic_salary * $this->periodsPerYear() / max((float) $this->days_per_week * 52, 1), 4),
        };
    }

    /** Annualised basic pay, used for SDL liability and reports. */
    public function annualBasic(): float
    {
        return round(match ($this->pay_basis ?? 'salary') {
            'hourly' => (float) $this->hourly_rate * (float) $this->hours_per_day * (float) $this->days_per_week * 52,
            'daily' => (float) $this->daily_rate * (float) $this->days_per_week * 52,
            default => (float) $this->basic_salary * $this->periodsPerYear(),
        }, 2);
    }

    public function ageOn(Carbon|string $date): ?int
    {
        return $this->date_of_birth ? (int) $this->date_of_birth->diffInYears(Carbon::parse($date)) : null;
    }

    public function effectiveCostCentreId(): ?int
    {
        return $this->cost_centre_id ?: $this->department?->cost_centre_id;
    }

    /** Date of birth from a valid SA ID number (YYMMDD…). */
    public static function birthDateFromId(?string $id): ?string
    {
        if (! $id || ! preg_match('/^(\d{2})(\d{2})(\d{2})\d{7}$/', $id, $m)) {
            return null;
        }
        $year = (int) $m[1] + ((int) $m[1] > (int) now()->format('y') ? 1900 : 2000);

        return checkdate((int) $m[2], (int) $m[3], $year) ? sprintf('%04d-%02d-%02d', $year, $m[2], $m[3]) : null;
    }

    /** Luhn check used by SA ID numbers. */
    public static function validSaId(?string $id): bool
    {
        if (! $id || ! preg_match('/^\d{13}$/', $id)) {
            return false;
        }
        $sum = 0;
        foreach (str_split(strrev($id)) as $i => $d) {
            $n = (int) $d * ($i % 2 ? 2 : 1);
            $sum += $n > 9 ? $n - 9 : $n;
        }

        return $sum % 10 === 0;
    }

    /** SARS income tax numbers: 10 digits starting 0, 1, 2, 3 or 9, with a modulus-10 check digit. */
    public static function validTaxNumber(?string $n): bool
    {
        if (! $n || ! preg_match('/^[01239]\d{9}$/', $n)) {
            return false;
        }

        return self::luhn($n);
    }

    private static function luhn(string $n): bool
    {
        $sum = 0;
        foreach (str_split(strrev($n)) as $i => $d) {
            $x = (int) $d * ($i % 2 ? 2 : 1);
            $sum += $x > 9 ? $x - 9 : $x;
        }

        return $sum % 10 === 0;
    }
}
