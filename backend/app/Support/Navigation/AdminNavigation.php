<?php

namespace App\Support\Navigation;

use App\Support\Icons\IconLibrary;
use Filament\Navigation\NavigationGroup;

/**
 * The staff panel menu in one place: which group every page sits in, the group order,
 * and the five modules of the sidebar switcher (Care, Money, Growth, People, Admin).
 * Pages keep their own $navigationGroup; it is remapped here, so this file is the only
 * one to change when the menu is reorganised.
 */
class AdminNavigation
{
    /** key => [label, icon, tone] */
    public const MODULES = [
        'care' => ['Care', 'pa-stethoscope', 'red'],
        'money' => ['Money', 'pa-wallet', 'blue'],
        'growth' => ['Growth', 'pa-zap', 'violet'],
        'people' => ['People', 'pa-users-round', 'amber'],
        'admin' => ['Admin', 'pa-shield-check', 'navy'],
    ];

    /** Group label => [module, collapsed]. Order here is the sidebar order. Module null = always shown. */
    public const GROUPS = [
        'My workspace' => [null, false],

        'Care desk' => ['care', false],
        'Patients & visits' => ['care', false],
        'Providers' => ['care', false],
        'Shuttle' => ['care', false],
        'Pharmacy & shop' => ['care', false],
        'Support' => ['care', false],
        'Care settings' => ['care', true],

        'Billing & claims' => ['money', false],
        'Finance' => ['money', false],
        'Accounting' => ['money', false],
        'Accounting reports' => ['money', true],
        'Accounting setup' => ['money', true],

        'Sales' => ['growth', false],
        'Sales setup' => ['growth', true],
        'Marketing' => ['growth', false],
        'CRM' => ['growth', false],
        'Officers' => ['growth', false],
        'CRM setup' => ['growth', true],
        'Website' => ['growth', false],

        'Payroll & HR' => ['people', false],
        'People & talent' => ['people', false],
        'Payroll compliance' => ['people', true],
        'Payroll setup' => ['people', true],

        'Users & access' => ['admin', false],
        'Privacy' => ['admin', false],
        'Settings' => ['admin', false],
    ];

    /** Whole old groups that move (old label => new label). */
    private const GROUP_MAP = [
        'Overview' => 'Care desk',
        'Clinical' => 'Patients & visits',
        'Ride Service' => 'Shuttle',
        'Marketplace' => 'Pharmacy & shop',
        'Commerce' => 'Pharmacy & shop',
        'Triage' => 'Care settings',
        'Billing' => 'Billing & claims',
        'Site' => 'Website',
        'Users & Access' => 'Users & access',
        'System' => 'Settings',
    ];

    /** Single pages that move ("old group|label" => new group). */
    private const ITEM_MAP = [
        'Clinical|Live consults' => 'Care desk',
        'Clinical|On-demand requests' => 'Care desk',
        'Clinical|Messages' => 'Care desk',
        'Clinical|Calls & recordings' => 'Care desk',
        'Clinical|Running-late alerts' => 'Care desk',
        'Ride Service|Live Dispatch' => 'Care desk',
        'Clinical|Doctor Profiles' => 'Providers',
        'Clinical|Clinics' => 'Providers',
        'Clinical|Services' => 'Providers',
        'Users & Access|Third Party Profiles' => 'Providers',
        'System|Provider Applications' => 'Providers',
        'System|Expiring documents' => 'Providers',
        'Ride Service|Shuttle settings' => 'Care settings',
        'Ride Service|Trip recording settings' => 'Care settings',
        'System|Triage Config' => 'Care settings',
        'System|Dispatch settings' => 'Care settings',
        'System|On-demand doctors' => 'Care settings',
        'System|Patient health & reminders' => 'Care settings',
        'System|Video consults' => 'Care settings',
        'System|Practice calls' => 'Care settings',
        'System|Recording storage' => 'Care settings',
        'System|Emergency Contacts' => 'Care settings',
        'System|Search: Conditions' => 'Care settings',
        'System|Commerce & alerts' => 'Care settings',
        'Support|Support settings' => 'Care settings',
        'Support|Newsletter' => 'Marketing',
        'System|Roles & Permissions' => 'Users & access',
        'System|Audit Trail' => 'Users & access',
    ];

    /** Item order inside merged groups (labels not listed keep their own sort, after these). */
    private const ORDER = [
        'Care desk' => ['Live requests', 'Live Dispatch', 'Live consults', 'On-demand requests', 'Triage Monitor', 'Messages', 'Calls & recordings', 'Running-late alerts', 'Reports'],
        'Patients & visits' => ['Appointments', 'Patient Profiles', 'Encounters', 'Prescriptions', 'Lab Requests', 'Reviews'],
        'Providers' => ['Doctor Profiles', 'Clinics', 'Third Party Profiles', 'Services', 'Provider Applications', 'Expiring documents'],
        'Shuttle' => ['Rides', 'Recurring Series', 'Driver Profiles', 'Ride Rate Cards', 'Trip recordings'],
        'Pharmacy & shop' => ['Orders', 'Products', 'Pharmacies', 'Categories', 'Promo codes', 'Referrals'],
        'Billing & claims' => ['Invoices', 'Payments', 'Claims', 'Medical Schemes', 'Online payments', 'Payment webhooks', 'Subscriptions', 'Subscription plans'],
        'Sales' => ['Dashboard', 'Pipeline', 'Opportunities', 'Forecast', 'Targets', 'My day', 'Field visits', 'Discount approvals', 'Commissions', 'Commission payouts', 'Agents'],
        'Sales setup' => ['Settings', 'Stages', 'Price books', 'Territories', 'Commission plans'],
        'Officers' => ['Operations', 'Team chat', 'Announcements', 'My daily report', 'Daily reports', 'Scorecards', 'Monthly report', 'Attendance', 'Transport', 'Chat oversight'],
        'Marketing' => ['Campaigns', 'Email sequences', 'Sequence enrolments', 'Segments', 'Sign-up forms', 'Newsletter', 'Do-not-email list'],
        'Website' => ['Pages', 'Menus', 'Templates', 'Media Library', 'Site content', 'Care categories', 'Theme Settings', 'Health Articles', 'Topic of the month', 'Testimonials', 'App Widgets'],
        'Users & access' => ['Users', 'Roles & Permissions', 'Login history', 'Audit Trail'],
        'Settings' => ['Settings', 'Features', 'Payment settings', 'Maps', 'Broadcast notification', 'Notification Log', 'System health', 'Demo data'],
    ];

    public static function sortFor(?string $group, string $label): ?int
    {
        $i = array_search($label, self::ORDER[$group] ?? [], true);

        return $i === false ? null : $i - 1000;
    }

    public static function groupFor(?string $group, string $label): ?string
    {
        if ($group === null || $group === '') {
            return $group;
        }

        return self::ITEM_MAP[$group.'|'.$label] ?? self::GROUP_MAP[$group] ?? $group;
    }

    /** @return list<NavigationGroup> */
    public static function navigationGroups(): array
    {
        $out = [];
        foreach (self::GROUPS as $label => [, $collapsed]) {
            $out[] = NavigationGroup::make($label)->collapsed($collapsed);
        }

        return $out;
    }

    /** Group label => module key, for the sidebar switcher. */
    public static function moduleMap(): array
    {
        return array_filter(array_map(fn ($g) => $g[0], self::GROUPS));
    }

    public static function switcherHtml(): string
    {
        $tabs = '';
        foreach (self::MODULES as $key => [$label, $icon, $tone]) {
            $tabs .= '<button type="button" class="pa-mod" data-pa-mod="'.$key.'" aria-pressed="false" style="--g:'.e(IconLibrary::gradient($tone)).'">'
                .'<span class="pa-mod-ic" aria-hidden="true">'.IconLibrary::svg($icon).'</span>'.e($label).'</button>';
        }

        return '<div class="pa-mods-wrap" data-pa-mods hidden>'
            .'<div class="pa-mods" role="group" aria-label="Menu modules">'.$tabs.'</div>'
            .'<script type="application/json" data-pa-mods-map>'.json_encode(self::moduleMap(), JSON_HEX_TAG | JSON_HEX_AMP).'</script>'
            .'</div>';
    }
}
