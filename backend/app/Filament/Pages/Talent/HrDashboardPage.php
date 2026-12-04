<?php

namespace App\Filament\Pages\Talent;

use App\Filament\Pages\Payroll\PayrollPage;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Services\Hr\HrAnalytics;
use BackedEnum;
use UnitEnum;

/** Staff → People & talent → HR dashboard: headcount, movement, expiries, pipeline, reviews, training and people matters. */
class HrDashboardPage extends PayrollPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = Acc::TALENT_GROUP;

    protected static ?string $navigationLabel = 'HR dashboard';

    protected static ?string $title = 'HR dashboard';

    protected static ?string $slug = 'people/dashboard';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.talent.dashboard';

    public static function canAccess(): bool
    {
        return Acc::can('people');
    }

    protected function getViewData(): array
    {
        return ['d' => app(HrAnalytics::class)->dashboard(Acc::can('cases')), 'recruit' => Acc::can('recruit'), 'hr' => Acc::can('hr'), 'cases' => Acc::can('cases')];
    }
}
