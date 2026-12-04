<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;

/** One SARS tax year: brackets, rebates, medical credits, UIF / SDL, retirement cap, ETI bands and related rates. */
class PayrollTaxTable extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_payroll_tax_tables';

    protected $guarded = ['id'];

    /** Employment Tax Incentive from 1 March 2022: per band, monthly ETI = base + pct% × (remuneration − from). */
    public const DEFAULT_ETI_BANDS = [
        ['from' => 0, 'to' => 2000, 'first_base' => 0, 'first_pct' => 75, 'second_base' => 0, 'second_pct' => 37.5],
        ['from' => 2000, 'to' => 4500, 'first_base' => 1500, 'first_pct' => 0, 'second_base' => 750, 'second_pct' => 0],
        ['from' => 4500, 'to' => 6500, 'first_base' => 1500, 'first_pct' => -75, 'second_base' => 750, 'second_pct' => -37.5],
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => \App\Casts\DateOnly::class, 'ends_on' => \App\Casts\DateOnly::class, 'brackets' => 'array', 'eti_bands' => 'array',
            'rebate_primary' => 'float', 'rebate_secondary' => 'float', 'rebate_tertiary' => 'float',
            'medical_credit_main' => 'float', 'medical_credit_additional' => 'float',
            'uif_rate' => 'float', 'uif_monthly_ceiling' => 'float', 'sdl_rate' => 'float', 'sdl_annual_threshold' => 'float',
            'retirement_cap_percent' => 'float', 'retirement_cap_annual' => 'float', 'official_interest_rate' => 'float',
            'coida_earnings_ceiling' => 'float', 'minimum_wage_hourly' => 'float',
        ];
    }

    public static function forDate(string $date): ?self
    {
        return static::query()->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->first();
    }

    /** Annual tax on $income before rebates, from the bracket table [{from, rate, base}]. */
    public function annualTax(float $income): float
    {
        $tax = 0.0;
        foreach (collect($this->brackets)->sortBy('from') as $b) {
            if ($income > (float) $b['from']) {
                $tax = (float) $b['base'] + ($income - (float) $b['from']) * (float) $b['rate'] / 100;
            }
        }

        return round($tax, 2);
    }

    public function rebatesForAge(?int $age): float
    {
        $age ??= 0;

        return $this->rebate_primary + ($age >= 65 ? $this->rebate_secondary : 0) + ($age >= 75 ? $this->rebate_tertiary : 0);
    }

    /** Annual tax after rebates (never negative). */
    public function taxAfterRebates(float $annualIncome, ?int $age): float
    {
        return max(round($this->annualTax(max($annualIncome, 0)) - $this->rebatesForAge($age), 2), 0);
    }

    /** Monthly medical scheme fees tax credit for a number of members (main member + dependants). */
    public function medicalCreditsMonthly(int $members): float
    {
        if ($members < 1) {
            return 0;
        }

        return round($this->medical_credit_main * min($members, 2) + $this->medical_credit_additional * max($members - 2, 0), 2);
    }

    /** Monthly ETI for a qualifying month number (1–24) and monthly remuneration (already grossed up to 160 hours). */
    public function etiMonthly(float $remuneration, int $qualifyingMonth): float
    {
        if ($qualifyingMonth < 1 || $qualifyingMonth > 24) {
            return 0;
        }
        $first = $qualifyingMonth <= 12;
        foreach ($this->eti_bands ?: self::DEFAULT_ETI_BANDS as $b) {
            if ($remuneration >= (float) $b['from'] && $remuneration < (float) $b['to']) {
                $base = (float) ($first ? $b['first_base'] : $b['second_base']);
                $pct = (float) ($first ? $b['first_pct'] : $b['second_pct']);

                return max(round($base + $pct / 100 * ($remuneration - (float) $b['from']), 2), 0);
            }
        }

        return 0;
    }
}
