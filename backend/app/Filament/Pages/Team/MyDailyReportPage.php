<?php

namespace App\Filament\Pages\Team;

use App\Models\Team\DailyReport;
use App\Services\Team\DailyReportService;
use App\Services\Team\TeamChat;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/** Staff → Officers → My daily report: the officer's end-of-day activity report. */
class MyDailyReportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = TeamChat::GROUP;

    protected static ?string $navigationLabel = 'My daily report';

    protected static ?string $title = 'My daily report';

    protected static ?string $slug = 'team/my-report';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.team.my-report';

    #[Url]
    public ?string $date = null;

    public string $achievements = '';

    public string $challenges = '';

    public string $plan_tomorrow = '';

    public string $support_needed = '';

    public static function canAccess(): bool
    {
        return DailyReportService::canWrite(Auth::user());
    }

    public static function getNavigationBadge(): ?string
    {
        $u = Auth::user();
        if (! $u || ! TeamChat::ready() || ! \App\Services\Field\Field::ready()) {
            return null;
        }
        $worked = \App\Services\Field\AttendanceService::today($u);
        $done = DailyReport::query()->where('user_id', $u->id)->whereDate('report_date', now()->toDateString())->whereIn('status', ['submitted', 'reviewed'])->exists();

        return $worked && ! $done ? 'Due' : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->load();
    }

    private function day(): Carbon
    {
        $d = $this->date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) ? Carbon::parse($this->date) : now();
        $min = now()->startOfDay()->subDays(DailyReportService::BACKFILL_DAYS);
        if ($d->gt(now()) || $d->lt($min)) {
            $d = now();
        }

        return $d->startOfDay();
    }

    private function load(): void
    {
        $this->date = $this->day()->toDateString();
        $r = app(DailyReportService::class)->forDay(Auth::user(), $this->day());
        $this->achievements = (string) $r?->achievements;
        $this->challenges = (string) $r?->challenges;
        $this->plan_tomorrow = (string) $r?->plan_tomorrow;
        $this->support_needed = (string) $r?->support_needed;
        $this->resetValidation();
    }

    public function updatedDate(): void
    {
        $this->load();
    }

    public function save(bool $submit = false): void
    {
        try {
            app(DailyReportService::class)->save(Auth::user(), $this->day(), [
                'achievements' => $this->achievements, 'challenges' => $this->challenges,
                'plan_tomorrow' => $this->plan_tomorrow, 'support_needed' => $this->support_needed,
            ], $submit);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $k => $msgs) {
                $this->addError($k, $msgs[0]);
            }
            Notification::make()->title('Not saved')->body(collect($e->errors())->flatten()->first())->danger()->send();

            return;
        }
        $this->resetValidation();
        Notification::make()->title($submit ? 'Report submitted' : 'Draft saved')->success()->send();
    }

    public function getSubheading(): ?string
    {
        return 'Due by '.DailyReportService::dueTime().' on the day. The numbers come from what you recorded in the system; add what they don\'t show.';
    }

    protected function getViewData(): array
    {
        $me = Auth::user();
        $day = $this->day();
        $r = app(DailyReportService::class)->forDay($me, $day);
        $locked = $r && in_array($r->status, ['submitted', 'reviewed'], true);

        return [
            'report' => $r,
            'locked' => $locked,
            'day' => $day,
            'metrics' => DailyReportService::describe($locked && $r->metrics ? $r->metrics : DailyReportService::metrics($me, $day)),
            'deadline' => DailyReportService::deadline($day),
            'history' => DailyReport::query()->where('user_id', $me->id)->orderByDesc('report_date')->limit(20)->with('reviewer:id,name')->get(),
            'min' => now()->subDays(DailyReportService::BACKFILL_DAYS)->toDateString(),
        ];
    }
}
