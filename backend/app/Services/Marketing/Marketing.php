<?php

namespace App\Services\Marketing;

use App\Models\Setting;
use App\Models\User;
use App\Services\Sales\Sales;
use Illuminate\Support\Facades\Schema;

/** Marketing access (on the Sales permissions: view = see campaigns and results, manage = create and send) and settings. */
class Marketing
{
    public const GROUP = 'Marketing';

    public const DEFAULT_HOURLY_LIMIT = 300;

    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Sales::ready() && Schema::hasTable('mkt_campaigns');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }

    public static function can(string $level = 'view', ?User $u = null): bool
    {
        return self::ready() && Sales::can($level === 'view' ? 'view' : 'manage', $u);
    }

    /** Most marketing emails sent in any hour (shared hosting mail limits). */
    public static function hourlyLimit(): int
    {
        $v = (int) Setting::get('marketing_hourly_limit', self::DEFAULT_HOURLY_LIMIT);

        return max(10, min(5000, $v ?: self::DEFAULT_HOURLY_LIMIT));
    }

    /** Postal address and company name for the footer of every marketing email (required by law). */
    public static function sender(): array
    {
        $c = app(\App\Http\Controllers\Accounting\PrintController::class)->company();

        return ['name' => $c['company_name'] ?: 'Prompt Aid', 'address' => trim((string) ($c['company_address'] ?? '')), 'email' => (string) ($c['company_email'] ?? '')];
    }
}
