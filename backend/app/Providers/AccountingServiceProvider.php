<?php

namespace App\Providers;

use App\Services\Accounting\Planning;
use App\Services\Accounting\PlatformBridge;
use App\Support\Tick;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

/** Accounting background work: marketplace → books (every 2 minutes) and recurring invoices/bills (daily). */
class AccountingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $safe = function (string $what, callable $fn) {
            try {
                if (self::ready()) {
                    $fn();
                }
            } catch (\Throwable $e) {
                Log::warning('[Accounting] '.$what.' failed: '.$e->getMessage());
            }
        };

        Tick::register('accounting.platform_posting', 120, fn () => $safe('platform posting', fn () => app(PlatformBridge::class)->run()));
        Tick::register('accounting.recurring', 3600, fn () => $safe('recurring documents', fn () => app(Planning::class)->runRecurring()));
        // POPIA: anonymise unsuccessful applicants once their retention period has passed.
        Tick::register('hr.applicant_retention', 86400, fn () => $safe('applicant retention', fn () => \Illuminate\Support\Facades\Schema::hasTable('hr_applications')
            && app(\App\Services\Hr\RecruitmentService::class)->purgeExpired()));
    }

    /** Tables exist (deploy migrates after the code lands; never break requests in between). */
    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Schema::hasTable('acc_settings') && Schema::hasTable('acc_accounts');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }
}
