<?php

namespace App\Filament\Pages\Team;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Team\DailyReport;
use App\Services\Team\DailyReportService;
use App\Services\Team\TeamChat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use UnitEnum;

/** Staff → Officers → Daily reports: managers read, sign off or return the officers' daily reports. */
class DailyReportsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = TeamChat::GROUP;

    protected static ?string $navigationLabel = 'Daily reports';

    protected static ?string $title = 'Daily reports';

    protected static ?string $slug = 'team/daily-reports';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.team.daily-reports';

    #[Url]
    public ?string $date = null;

    #[Url]
    public string $show = 'all';

    public static function canAccess(): bool
    {
        return DailyReportService::canReview(Auth::user());
    }

    public static function getNavigationBadge(): ?string
    {
        if (! TeamChat::ready() || ! static::canAccess()) {
            return null;
        }
        $n = DailyReport::query()->where('status', 'submitted')->where('user_id', '!=', Auth::id())->count();

        return $n > 0 ? (string) $n : null;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->clean();
    }

    private function clean(): void
    {
        $this->date = $this->date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) && Carbon::parse($this->date)->lte(now()) ? $this->date : now()->toDateString();
        $this->show = in_array($this->show, ['all', 'waiting'], true) ? $this->show : 'all';
    }

    public function updated(): void
    {
        $this->clean();
    }

    public function getSubheading(): ?string
    {
        return 'Due by '.DailyReportService::dueTime().' each day. Sign a report off, or return it if something is missing.';
    }

    public function reviewAction(): Action
    {
        return Action::make('review')->label('Sign off')->color('success')->icon('heroicon-o-check')
            ->modalHeading(fn (array $arguments) => 'Sign off '.(DailyReport::query()->with('user')->find($arguments['report'] ?? 0)?->user?->name ?? '').'\'s report')
            ->schema([Textarea::make('note')->label('Comment for the officer (optional)')->rows(3)->maxLength(2000)])
            ->action(function (array $data, array $arguments) {
                $r = DailyReport::query()->findOrFail((int) ($arguments['report'] ?? 0));
                Acc::orHalt(fn () => app(DailyReportService::class)->review($r, Auth::user(), $data['note'] ?? null), 'Signed off');
            });
    }

    public function returnAction(): Action
    {
        return Action::make('return')->label('Return')->color('warning')->icon('heroicon-o-arrow-uturn-left')
            ->modalHeading('Return for more detail')
            ->schema([Textarea::make('note')->label('What is missing?')->required()->minLength(5)->rows(3)->maxLength(2000)])
            ->action(function (array $data, array $arguments) {
                $r = DailyReport::query()->findOrFail((int) ($arguments['report'] ?? 0));
                Acc::orHalt(fn () => app(DailyReportService::class)->returnForMore($r, Auth::user(), $data['note']), 'Returned to the officer');
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('deadline')->label('Deadline')->icon('heroicon-o-clock')->color('gray')->modalWidth('sm')
                ->visible(fn () => Auth::user()?->hasPermission(DailyReportService::PERMISSION))
                ->fillForm(fn () => ['due' => DailyReportService::dueTime()])
                ->schema([TimePicker::make('due')->label('Reports are due by')->seconds(false)->required()
                    ->helperText('Officers on duty who have not reported get a reminder then, and you get the day\'s summary.')])
                ->action(fn (array $data) => Acc::orHalt(fn () => app(DailyReportService::class)->saveDueTime(substr((string) $data['due'], 0, 5), Auth::user()), 'Saved')),
        ];
    }

    protected function getViewData(): array
    {
        $day = Carbon::parse($this->date);
        $reports = DailyReport::query()->with(['user:id,name', 'reviewer:id,name'])->whereDate('report_date', $day->toDateString())
            ->where('status', '!=', 'draft')
            ->get()->sortBy(fn ($r) => [$r->status === 'submitted' ? 0 : 1, $r->user?->name])->values();
        $waiting = DailyReport::query()->with('user:id,name')->where('status', 'submitted')->where('user_id', '!=', Auth::id())
            ->orderBy('report_date')->limit(100)->get();

        return [
            'day' => $day,
            'reports' => $this->show === 'waiting' ? $waiting : $reports,
            'waitingCount' => $waiting->count(),
            'missing' => $this->show === 'waiting' ? collect() : DailyReportService::missing($day),
            'drafts' => DailyReport::query()->whereDate('report_date', $day->toDateString())->where('status', 'draft')->with('user:id,name')->get(),
            'me' => Auth::user(),
        ];
    }
}
