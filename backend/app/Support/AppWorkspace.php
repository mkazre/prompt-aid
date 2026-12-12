<?php

namespace App\Support;

use App\Models\Accounting\Employee;
use App\Models\User;
use App\Services\Crm\Crm;
use App\Services\Crm\PortalService;
use App\Services\Field\Field;
use App\Services\Sales\AgentService;
use App\Services\Sales\CommissionService;
use App\Services\Sales\Sales;
use App\Services\Team\DailyReportService;
use App\Services\Team\TeamChat;

/**
 * Which part of the mobile app a signed-in person gets, worked out on the server so the app never guesses:
 *  - "sales":    Prompt Aid staff with Sales or CRM access (reps and field officers) → the sales tabs.
 *  - "agent":    an external commission agent (a normal login linked to an active agent record).
 *  - "business": a business customer's contact person with portal access.
 *  - null:       everyone else (patients, doctors, drivers, ...) keep their role's tabs.
 * Agents and business contacts keep the patient tabs and get an extra section.
 */
class AppWorkspace
{
    public const STAFF_ROLES = [User::ROLE_SUPER_ADMIN, User::ROLE_EMPLOYEE];

    public static function isStaff(?User $u): bool
    {
        return $u && $u->status === 'active' && in_array($u->role, self::STAFF_ROLES, true);
    }

    public static function sales(?User $u): bool
    {
        return self::isStaff($u) && self::safe(fn () => Field::can($u));
    }

    public static function for(?User $u): ?string
    {
        if (! $u || $u->status !== 'active') {
            return null;
        }
        if (self::sales($u)) {
            return 'sales';
        }
        if (self::safe(fn () => AgentService::forUser($u) !== null)) {
            return 'agent';
        }
        if (self::safe(fn () => PortalService::hasAccess($u))) {
            return 'business';
        }

        return null;
    }

    /** What the app may show; every endpoint checks again on the server. @return array<string, bool> */
    public static function features(?User $u): array
    {
        $sales = self::sales($u);

        return [
            'field' => $sales && self::safe(fn () => Field::ready()),
            'leads' => $sales && self::safe(fn () => Crm::can('view', $u)),
            'pipeline' => $sales && self::safe(fn () => Sales::can('view', $u)),
            'chat' => $sales && self::safe(fn () => TeamChat::ready() && TeamChat::can($u)),
            'announcements' => self::isStaff($u) && self::safe(fn () => TeamChat::ready()),
            'daily_report' => $sales && self::safe(fn () => TeamChat::ready() && DailyReportService::canWrite($u)),
            'scorecard' => $sales && self::safe(fn () => TeamChat::ready()),
            'commissions' => $sales && self::safe(fn () => CommissionService::ready() && CommissionService::planFor($u) !== null),
            'ess' => self::isStaff($u) && self::safe(fn () => Employee::forUser($u) !== null),
            'agent' => ! $sales && self::safe(fn () => AgentService::forUser($u) !== null),
            'business' => ! $sales && self::safe(fn () => PortalService::hasAccess($u)),
        ];
    }

    /** A module that isn't installed yet (missing tables) never breaks login. */
    private static function safe(callable $f): bool
    {
        try {
            return (bool) $f();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
