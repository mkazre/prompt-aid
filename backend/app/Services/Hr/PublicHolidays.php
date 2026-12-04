<?php

namespace App\Services\Hr;

use App\Models\Hr\PublicHoliday;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * South African public holidays (Public Holidays Act 36 of 1994): the twelve statutory days, Easter-based Good Friday and
 * Family Day, the Sunday-to-Monday rule, plus any extra days declared for a year (added under Payroll setup → Public holidays).
 */
class PublicHolidays
{
    /** @var array<int, array<string, string>> */
    private static array $cache = [];

    /** @return array<string, string> Y-m-d => name */
    public static function forYear(int $year): array
    {
        if (isset(self::$cache[$year])) {
            return self::$cache[$year];
        }
        $easter = self::easter($year);
        $fixed = [
            [1, 1, "New Year's Day"], [3, 21, 'Human Rights Day'], [4, 27, 'Freedom Day'], [5, 1, "Workers' Day"], [6, 16, 'Youth Day'],
            [8, 9, "National Women's Day"], [9, 24, 'Heritage Day'], [12, 16, 'Day of Reconciliation'], [12, 25, 'Christmas Day'], [12, 26, 'Day of Goodwill'],
        ];
        $days = [
            $easter->copy()->subDays(2)->toDateString() => 'Good Friday',
            $easter->copy()->addDay()->toDateString() => 'Family Day',
        ];
        foreach ($fixed as [$m, $d, $name]) {
            $date = Carbon::create($year, $m, $d);
            $days[$date->toDateString()] = $name;
        }
        // A holiday on a Sunday moves to the Monday.
        foreach ($days as $date => $name) {
            $c = Carbon::parse($date);
            if ($c->isSunday()) {
                $mon = $c->copy()->addDay()->toDateString();
                $days[$mon] = isset($days[$mon]) ? $days[$mon] : $name.' (observed)';
            }
        }
        if (Schema::hasTable('hr_public_holidays')) {
            foreach (PublicHoliday::query()->whereYear('date', $year)->get() as $h) {
                $days[$h->date->toDateString()] = $h->name;
            }
        }
        ksort($days);

        return self::$cache[$year] = $days;
    }

    /** Easter Sunday (Gregorian, anonymous algorithm) — no calendar extension needed. */
    public static function easter(int $y): Carbon
    {
        $a = $y % 19;
        $b = intdiv($y, 100);
        $c = $y % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($y, $month, $day)->startOfDay();
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function name(Carbon|string $date): ?string
    {
        $d = Carbon::parse($date);

        return self::forYear($d->year)[$d->toDateString()] ?? null;
    }

    public static function is(Carbon|string $date): bool
    {
        return self::name($date) !== null;
    }

    /** @return array<string, string> */
    public static function between(Carbon|string $from, Carbon|string $to): array
    {
        $f = Carbon::parse($from)->startOfDay();
        $t = Carbon::parse($to)->startOfDay();
        $out = [];
        for ($y = $f->year; $y <= $t->year; $y++) {
            foreach (self::forYear($y) as $date => $name) {
                if ($date >= $f->toDateString() && $date <= $t->toDateString()) {
                    $out[$date] = $name;
                }
            }
        }

        return $out;
    }
}
