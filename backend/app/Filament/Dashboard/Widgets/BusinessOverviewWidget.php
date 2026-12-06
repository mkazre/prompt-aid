<?php

namespace App\Filament\Dashboard\Widgets;

use App\Models\User;
use App\Services\Dashboard\PlatformOverview;
use App\Support\Icons\IconLibrary;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

/**
 * Top of the super admin's main dashboard: a greeting band, gradient shortcut cards to
 * the main parts of the panel, KPI tiles and 12-month charts (PlatformOverview).
 * The live command centre follows underneath.
 */
class BusinessOverviewWidget extends Widget
{
    protected string $view = 'filament.dashboard.overview';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -10;

    // Render with the page (no loading placeholder): it is cached and quick.
    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return Auth::user()?->role === User::ROLE_SUPER_ADMIN;
    }

    /** [class, label, icon, tone, count key, caption] — shown only when the person may open the page. */
    private const SHORTCUTS = [
        [\App\Filament\Pages\LiveRequests::class, 'Live requests', 'pa-siren', 'red', null, 'Doctor-now and shuttle, live'],
        [\App\Filament\Resources\Appointments\AppointmentResource::class, 'Appointments', 'pa-calendar-check', 'blue', 'appointments_today', 'booked for today'],
        [\App\Filament\Pages\LiveDispatch::class, 'Shuttle dispatch', 'pa-van', 'amber', 'rides_active', 'rides on the go'],
        [\App\Filament\Resources\Orders\OrderResource::class, 'Pharmacy orders', 'pa-pill', 'pink', 'orders_open', 'open orders'],
        [\App\Filament\Resources\Claims\ClaimResource::class, 'Claims', 'pa-shield-plus', 'teal', 'claims_open', 'to submit or follow up'],
        [\App\Filament\Pages\Accounting\AccountingDashboard::class, 'Accounting', 'pa-receipt', 'navy', null, 'Books, VAT and reports'],
        [\App\Filament\Pages\Sales\PipelineBoardPage::class, 'Sales pipeline', 'pa-zap', 'violet', 'deals_open', 'open deals'],
        [\App\Filament\Resources\Crm\Leads\LeadResource::class, 'CRM leads', 'pa-user-round-plus', 'indigo', 'leads_open', 'open leads'],
        [\App\Filament\Resources\Payroll\Employees\EmployeeResource::class, 'Payroll & HR', 'pa-users-round', 'orange', 'employees', 'employees'],
        [\App\Filament\Resources\SupportTickets\SupportTicketResource::class, 'Support', 'pa-message-circle-heart', 'green', 'tickets_open', 'open tickets'],
    ];

    protected function getViewData(): array
    {
        $data = rescue(fn () => app(PlatformOverview::class)->get(), null, false);

        $shortcuts = [];
        foreach (self::SHORTCUTS as [$class, $label, $icon, $tone, $countKey, $caption]) {
            if (! class_exists($class)) {
                continue;
            }
            $allowed = rescue(fn () => method_exists($class, 'canAccess') ? $class::canAccess() : $class::canViewAny(), false, false);
            if (! $allowed) {
                continue;
            }
            $url = rescue(fn () => method_exists($class, 'getUrl') ? $class::getUrl(panel: 'admin') : null, null, false);
            if (! $url) {
                continue;
            }
            $shortcuts[] = [
                'label' => $label, 'url' => $url, 'svg' => IconLibrary::svg($icon), 'grad' => IconLibrary::gradient($tone),
                'count' => $countKey ? ($data['counts'][$countKey] ?? 0) : null, 'caption' => $caption,
            ];
        }

        $hour = (int) now()->format('G');

        return [
            'd' => $data,
            'shortcuts' => $shortcuts,
            'greeting' => $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening'),
            'firstName' => explode(' ', trim((string) Auth::user()?->name))[0] ?: 'there',
        ];
    }
}
