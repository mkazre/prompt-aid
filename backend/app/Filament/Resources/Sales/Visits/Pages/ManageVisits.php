<?php

namespace App\Filament\Resources\Sales\Visits\Pages;

use App\Filament\Pages\Sales\MyDayPage;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Visits\VisitResource;
use App\Models\Sales\Visit;
use App\Services\Sales\VisitService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ManageVisits extends ManageRecords
{
    protected static string $resource = VisitResource::class;

    public function getSubheading(): ?string
    {
        return 'Plan visits to customers, prospects, providers being onboarded or outreach venues, then check in and out on site from your phone ("My day"). Each finished visit goes on the customer\'s or lead\'s timeline.';
    }

    public function getTabs(): array
    {
        $base = fn () => VisitService::visible(Visit::query());
        $today = fn (Builder $query) => $query->whereBetween('planned_at', [now()->startOfDay(), now()->endOfDay()]);
        $upcoming = fn (Builder $query) => $query->where('status', 'planned')->where('planned_at', '>', now()->endOfDay());
        $missed = fn (Builder $query) => $query->missed();

        return [
            'today' => Tab::make('Today')->modifyQueryUsing($today)->badge($today($base())->count() ?: null),
            'upcoming' => Tab::make('Upcoming')->modifyQueryUsing(fn (Builder $query) => $upcoming($query)->reorder('planned_at')),
            'missed' => Tab::make('Missed')->modifyQueryUsing($missed)->badge($missed($base())->count() ?: null)->badgeColor('danger'),
            'done' => Tab::make('Done')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'completed')),
            'all' => Tab::make('All'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('myday')->label('My day')->icon('heroicon-o-device-phone-mobile')->color('gray')->url(MyDayPage::getUrl())->visible(fn () => MyDayPage::canAccess()),
            CreateAction::make()->label('Plan a visit')->modalWidth('2xl')->visible(fn () => VisitService::fieldStaff(Auth::user()))
                ->using(fn (array $data) => Acc::orHalt(fn () => app(VisitService::class)->save(new Visit, $data, Auth::user()))),
        ];
    }
}
