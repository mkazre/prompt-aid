<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

/** A kind of leave (annual, sick, family responsibility…) with its BCEA accrual rule. */
class LeaveType extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_leave_types';

    protected $guarded = ['id'];

    public const ACCRUALS = [
        'monthly' => 'Earned monthly (days a year ÷ 12)',
        'sick_cycle' => 'Sick-leave cycle (BCEA: 36 months; 1 day per 26 worked in the first 6 months)',
        'annual_grant' => 'Granted at the start of each leave year',
        'none' => 'No balance (unlimited / per event, e.g. unpaid, maternity)',
    ];

    protected function casts(): array
    {
        return ['days_per_year' => 'float', 'max_carry_over' => 'float', 'is_paid' => 'boolean', 'allow_negative' => 'boolean',
            'allow_half_days' => 'boolean', 'payout_on_termination' => 'boolean', 'is_system' => 'boolean', 'is_active' => 'boolean'];
    }

    public function tracksBalance(): bool
    {
        return $this->accrual !== 'none';
    }

    public static function options(bool $activeOnly = true): array
    {
        return self::query()->when($activeOnly, fn ($query) => $query->where('is_active', true))->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function byCode(string $code): ?self
    {
        return self::query()->where('code', $code)->first();
    }
}
