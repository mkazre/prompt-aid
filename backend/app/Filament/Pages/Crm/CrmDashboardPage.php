<?php

namespace App\Filament\Pages\Crm;

use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Services\Crm\ActivityService;
use App\Services\Crm\Crm;
use App\Services\Crm\CrmAnalytics;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → CRM → Dashboard: pipeline, proposals, contracts, sources and my follow-ups. */
class CrmDashboardPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'CRM dashboard';

    protected static ?string $slug = 'crm/dashboard';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.crm.dashboard';

    public static function canAccess(): bool
    {
        return Crm::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    /** Tick a follow-up off from the dashboard. */
    public function done(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $r = \App\Models\Crm\Reminder::query()->whereKey($id)->where('user_id', Auth::id())->first();
        if ($r) {
            app(ActivityService::class)->done($r, Auth::user());
        }
    }

    protected function getViewData(): array
    {
        return ['d' => app(CrmAnalytics::class)->dashboard(Auth::user()), 'leadsUrl' => LeadResource::getUrl('index')];
    }
}
