<?php

namespace App\Filament\Pages\Team;

use App\Services\Team\DailyReportService;
use App\Services\Team\OperationsReport;
use App\Services\Team\TeamChat;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Officers → Operations: the executive dashboard for the officers' team (today and the month so far). */
class OperationsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static string|UnitEnum|null $navigationGroup = TeamChat::GROUP;

    protected static ?string $navigationLabel = 'Operations';

    protected static ?string $title = 'Officers operations';

    protected static ?string $slug = 'team/operations';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.team.operations';

    public static function canAccess(): bool
    {
        return DailyReportService::canReview(Auth::user());
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        if (\App\Services\Field\Field::ready() && \App\Services\Field\Field::canTrack()) {
            \App\Services\Field\Field::logView('operations dashboard: today\'s shift check-ins');
        }
    }

    public function getSubheading(): ?string
    {
        return now()->format('l j F').' · field coverage today, partnership pipelines, onboarding, tasks and KPIs for '.now()->format('F').'.';
    }

    protected function getViewData(): array
    {
        return ['d' => app(OperationsReport::class)->dashboard(), 'canTrack' => \App\Services\Field\Field::canTrack(), 'canOversee' => TeamChat::canOversee()];
    }
}
