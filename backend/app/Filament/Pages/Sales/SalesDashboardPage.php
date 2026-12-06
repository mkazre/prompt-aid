<?php

namespace App\Filament\Pages\Sales;

use App\Services\Sales\SalesAnalytics;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Sales → Dashboard: pipeline, this month's forecast, win rate and deals closing soon. */
class SalesDashboardPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static string|UnitEnum|null $navigationGroup = Sales::GROUP;

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'Sales dashboard';

    protected static ?string $slug = 'sales/dashboard';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.sales.dashboard';

    public static function canAccess(): bool
    {
        return Sales::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getSubheading(): ?string
    {
        return Sales::can('manage') ? 'The whole sales team. Amounts exclude VAT.' : 'Your deals. Amounts exclude VAT.';
    }

    protected function getViewData(): array
    {
        return ['d' => app(SalesAnalytics::class)->dashboard(Auth::user())];
    }
}
