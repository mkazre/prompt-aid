<?php

namespace App\Services\Hr;

use App\Models\Hr\LeaveType;
use Illuminate\Support\Facades\Schema;

/** The BCEA leave types. Idempotent: adds missing types only; HR can rename them, change the days or add their own. */
class LeaveTypeCatalogue
{
    // code, name, accrual, days/yr (5-day week), cycle months, carry-over, min service months, paid, negative, note after days, pay out on exit, colour, sort, description
    public const TYPES = [
        ['ANNUAL', 'Annual leave', 'monthly', 15, 12, null, 0, true, false, null, true, '#1F7A4C', 1,
            'BCEA: 21 consecutive days (15 working days on a 5-day week) per 12-month leave cycle, earned monthly. Unused days are paid out when someone leaves.'],
        ['SICK', 'Sick leave', 'sick_cycle', 30, 36, null, 0, true, false, 2, false, '#C8102E', 2,
            'BCEA: 6 weeks (30 days on a 5-day week) in each 36-month cycle; 1 day for every 26 worked in the first 6 months. A medical certificate is needed for more than 2 days in a row.'],
        ['FAMILY', 'Family responsibility leave', 'annual_grant', 3, 12, 0, 4, true, false, null, false, '#1F4E7A', 3,
            'BCEA: 3 days a year after 4 months of service (birth or illness of a child, death of a close family member).'],
        ['MATERNITY', 'Maternity leave', 'none', 0, 12, null, 0, false, false, null, false, '#B7791F', 4,
            'BCEA: 4 consecutive months. Unpaid by the employer unless your policy says otherwise; the employee claims from UIF.'],
        ['PARENTAL', 'Parental leave', 'none', 0, 12, null, 0, false, false, null, false, '#B7791F', 5,
            'BCEA: 10 consecutive days for a parent who is not on maternity leave (claimed from UIF).'],
        ['STUDY', 'Study leave', 'annual_grant', 0, 12, 0, 0, true, false, null, false, '#6E6A62', 6,
            'Set the days a year your policy allows (0 until you do).'],
        ['UNPAID', 'Unpaid leave', 'none', 0, 12, null, 0, false, false, null, false, '#6E6A62', 9,
            'Deducted from pay for the working days taken.'],
    ];

    public static function ensure(): void
    {
        if (! Schema::hasTable('hr_leave_types')) {
            return;
        }
        foreach (self::TYPES as [$code, $name, $accrual, $days, $cycle, $carry, $min, $paid, $neg, $note, $payout, $color, $sort, $desc]) {
            if (LeaveType::query()->where('code', $code)->exists()) {
                continue;
            }
            LeaveType::query()->create([
                'code' => $code, 'name' => $name, 'accrual' => $accrual, 'days_per_year' => $days, 'cycle_months' => $cycle, 'max_carry_over' => $carry,
                'min_service_months' => $min, 'is_paid' => $paid, 'allow_negative' => $neg, 'allow_half_days' => true, 'note_required_after_days' => $note,
                'payout_on_termination' => $payout, 'color' => $color, 'is_system' => true, 'sort' => $sort, 'description' => $desc,
            ]);
        }
    }
}
