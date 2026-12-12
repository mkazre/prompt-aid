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

        // CRM: follow-up reminders, then once a day expire old proposals and handle contract renewals.
        Tick::register('crm.reminders', 120, fn () => $safe('CRM reminders', fn () => \App\Services\Crm\Crm::ready() && app(\App\Services\Crm\ActivityService::class)->sendDue()));
        // Field work: shifts left open on earlier days are flagged; old GPS coordinates are removed (POPIA retention).
        Tick::register('field.daily', 86400, fn () => $safe('field daily', fn () => \App\Services\Field\Field::ready()
            && (app(\App\Services\Field\AttendanceService::class)->closeStale() + app(\App\Services\Field\AttendanceService::class)->purgeLocations()) >= 0));
        Tick::register('team.daily', 86400, fn () => $safe('team daily', fn () => \App\Services\Team\TeamChat::ready() && app(\App\Services\Team\TeamChat::class)->purge() >= 0));
        Tick::register('team.reports', 900, fn () => $safe('daily report reminders', fn () => \App\Services\Team\TeamChat::ready() && app(\App\Services\Team\DailyReportService::class)->remind() >= 0));
        Tick::register('crm.daily', 86400, fn () => $safe('CRM daily', function () {
            if (\App\Services\Crm\Crm::ready()) {
                app(\App\Services\Crm\ProposalService::class)->expireOld();
                app(\App\Services\Crm\ContractService::class)->renewalTick();
                if (\Illuminate\Support\Facades\Schema::hasTable('crm_tasks')) {
                    app(\App\Services\Crm\TaskService::class)->dueTick();
                    if (\App\Services\Crm\DepartmentService::ready()) {
                        app(\App\Services\Crm\TaskService::class)->autoEscalate();
                    }
                }
                if (\App\Services\Crm\PortalService::ready()) {
                    app(\App\Services\Crm\CredentialService::class)->noticeTick();
                }
            }
        }));
        // Marketing: campaign batches and sequence emails (both under the hourly sending limit).
        Tick::register('marketing.send', 60, fn () => $safe('marketing emails', function () {
            if (\App\Services\Marketing\Marketing::ready()) {
                app(\App\Services\Marketing\CampaignService::class)->process();
                app(\App\Services\Marketing\SequenceService::class)->process();
            }
        }));
        // Sales: commission earned from invoice payments (also refreshed when the Commissions page or agent portal opens).
        Tick::register('sales.commissions', 3600, fn () => $safe('sales commissions', fn () => \App\Services\Sales\CommissionService::ready()
            && app(\App\Services\Sales\CommissionService::class)->sync()));
        // A provider application on the website becomes a CRM lead (never blocks the application itself).
        \App\Models\ProviderApplication::created(function (\App\Models\ProviderApplication $app) {
            try {
                if (\App\Services\Crm\Crm::ready()) {
                    app(\App\Services\Crm\LeadService::class)->fromProviderApplication($app);
                }
            } catch (\Throwable $e) {
                Log::warning('[CRM] lead from provider application failed: '.$e->getMessage());
            }
        });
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
