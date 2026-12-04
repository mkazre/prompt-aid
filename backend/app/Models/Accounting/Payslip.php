<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payslip extends Model
{
    protected $table = 'acc_payslips';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'basic_salary' => 'float', 'allowances' => 'float', 'gross' => 'float', 'retirement' => 'float', 'paye' => 'float',
            'uif_employee' => 'float', 'uif_employer' => 'float', 'sdl' => 'float', 'other_deductions' => 'float', 'net' => 'float',
            'cash_earnings' => 'float', 'fringe_benefits' => 'float', 'taxable_income' => 'float', 'total_deductions' => 'float',
            'employer_contributions' => 'float', 'eti' => 'float', 'uif_remuneration' => 'float', 'sdl_remuneration' => 'float',
            'hours_worked' => 'float', 'days_worked' => 'float', 'is_final' => 'boolean', 'emailed_at' => 'datetime',
            'workings' => 'array', 'ytd' => 'array', 'warnings' => 'array',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class)->orderBy('sort')->orderBy('id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Hr\Department::class);
    }
}
