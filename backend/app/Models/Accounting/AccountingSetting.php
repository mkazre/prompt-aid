<?php

namespace App\Models\Accounting;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/** Singleton settings row for the books. */
class AccountingSetting extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_settings';

    protected $guarded = ['id'];

    protected array $auditIgnore = ['platform_last_run_at', 'platform_last_error'];

    protected function casts(): array
    {
        return [
            'lock_date' => \App\Casts\DateOnly::class, 'platform_posting_from' => \App\Casts\DateOnly::class, 'platform_last_run_at' => 'datetime',
            'vat_registered' => 'boolean', 'quote_valid_days' => 'integer', 'platform_posting_enabled' => 'boolean',
            'eti_enabled' => 'boolean', 'sdl_registered' => 'boolean', 'payslip_password' => 'boolean', 'monthly_pay_day' => 'integer', 'mileage_rate' => 'float', 'receipt_required_over' => 'float',
            'careers_enabled' => 'boolean', 'applicant_retention_months' => 'integer', 'warning_verbal_months' => 'integer', 'warning_written_months' => 'integer', 'warning_final_months' => 'integer',
            'portal_enabled' => 'boolean', 'credential_notify_customer' => 'boolean', 'credential_rules' => 'array',
            'sales_win_on_accept' => 'boolean', 'sales_rep_max_discount' => 'float', 'sales_manager_max_discount' => 'float',
        ];
    }

    public static function current(): self
    {
        $s = static::query()->orderBy('id')->first();
        if (! $s) {
            $s = static::query()->create([]);
            $s = $s->fresh();
        }

        return $s;
    }

    /** First day of the financial year containing $date (SA default: 1 March). */
    public function yearStart(DateTimeInterface $date): CarbonImmutable
    {
        $d = CarbonImmutable::instance($date)->startOfDay();
        $start = $d->setDate($d->year, (int) $this->financial_year_start_month, 1);

        return $start->greaterThan($d) ? $start->subYear() : $start;
    }
}
