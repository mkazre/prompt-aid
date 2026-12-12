<?php

namespace App\Filament\Pages\Team;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Team\KpiTarget;
use App\Models\User;
use App\Services\Team\DailyReportService;
use App\Services\Team\Scorecard;
use App\Services\Team\TeamChat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use UnitEnum;

/** Staff → Officers → Scorecards: monthly KPI scorecards (managers see everyone, officers their own). */
class ScorecardsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static string|UnitEnum|null $navigationGroup = TeamChat::GROUP;

    protected static ?string $navigationLabel = 'Scorecards';

    protected static ?string $title = 'KPI scorecards';

    protected static ?string $slug = 'team/scorecards';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.pages.team.scorecards';

    #[Url]
    public ?string $month = null;

    public static function canAccess(): bool
    {
        return DailyReportService::canWrite(Auth::user()) || DailyReportService::canReview(Auth::user());
    }

    public static function canSeeAll(): bool
    {
        return DailyReportService::canReview(Auth::user());
    }

    public static function canSetTargets(): bool
    {
        return (bool) Auth::user()?->hasPermission(DailyReportService::PERMISSION) && TeamChat::ready();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->clean();
    }

    private function clean(): void
    {
        $this->month = $this->month && preg_match('/^\d{4}-\d{2}$/', $this->month) ? $this->month : now()->format('Y-m');
    }

    public function updatedMonth(): void
    {
        $this->clean();
    }

    public function getSubheading(): ?string
    {
        return 'Worked out from what is recorded: shifts, verified visits, leads, provider intakes, tasks and daily reports. Each KPI counts up to 100% of its target; the score is their average.';
    }

    private static function targetFields(bool $team): array
    {
        return [Grid::make(2)->schema(collect(Scorecard::METRICS)->map(fn ($m, $key) => TextInput::make($key)->label($m[0])->numeric()->minValue(0.01)
            ->maxValue($m[2] === '%' ? 100 : null)->suffix($m[2])->required($team)
            ->placeholder($team ? null : 'Team default'))->values()->all())];
    }

    public function targetsAction(): Action
    {
        return Action::make('targets')->label('Targets')->modalWidth('2xl')
            ->visible(fn () => static::canSetTargets())
            ->modalHeading(fn (array $arguments) => 'Monthly targets for '.(User::query()->find($arguments['user'] ?? 0)?->name ?? 'the officer'))
            ->modalDescription('Leave a box empty to use the team target.')
            ->fillForm(fn (array $arguments) => KpiTarget::query()->where('user_id', (int) ($arguments['user'] ?? 0))->pluck('target', 'metric')->all())
            ->schema(self::targetFields(false))
            ->action(fn (array $data, array $arguments) => Acc::orHalt(fn () => app(Scorecard::class)->setTargets((int) ($arguments['user'] ?? 0), $data, Auth::user()), 'Targets saved'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('teamTargets')->label('Team targets')->icon('heroicon-o-adjustments-horizontal')->color('gray')->modalWidth('2xl')
                ->visible(fn () => static::canSetTargets())
                ->modalDescription('Monthly targets for every officer, unless an officer has their own.')
                ->fillForm(fn () => Scorecard::targets())
                ->schema(self::targetFields(true))
                ->action(fn (array $data) => Acc::orHalt(fn () => app(Scorecard::class)->setTargets(null, $data, Auth::user()), 'Team targets saved')),
        ];
    }

    protected function getViewData(): array
    {
        $m = Carbon::createFromFormat('Y-m-d', $this->month.'-01')->startOfMonth();
        $svc = app(Scorecard::class);
        $cards = static::canSeeAll() ? $svc->team($m) : $svc->team($m, Auth::user());
        $scores = $cards->pluck('score')->filter(fn ($s) => $s !== null);

        return ['m' => $m, 'cards' => $cards, 'team' => $scores->isNotEmpty() ? (int) round($scores->avg()) : null, 'all' => static::canSeeAll(),
            'canTarget' => static::canSetTargets()];
    }
}
