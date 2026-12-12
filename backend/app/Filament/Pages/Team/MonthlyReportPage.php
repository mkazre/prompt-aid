<?php

namespace App\Filament\Pages\Team;

use App\Services\Team\DailyReportService;
use App\Services\Team\OperationsReport;
use App\Services\Team\TeamChat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Staff → Officers → Monthly report: the consolidated monthly operations and expenditure report (print or CSV). */
class MonthlyReportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = TeamChat::GROUP;

    protected static ?string $navigationLabel = 'Monthly report';

    protected static ?string $title = 'Monthly operations report';

    protected static ?string $slug = 'team/monthly-report';

    protected static ?int $navigationSort = 7;

    protected string $view = 'filament.pages.team.monthly-report';

    #[Url]
    public ?string $month = null;

    public static function canAccess(): bool
    {
        return DailyReportService::canReview(Auth::user());
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->clean();
    }

    private function clean(): void
    {
        $this->month = $this->month && preg_match('/^\d{4}-\d{2}$/', $this->month) ? $this->month : now()->subMonthNoOverflow()->format('Y-m');
    }

    public function updatedMonth(): void
    {
        $this->clean();
    }

    private function m(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->month.'-01')->startOfMonth();
    }

    public function getSubheading(): ?string
    {
        return 'Field coverage, partnership pipelines, onboarding, tasks, KPIs, daily reports, expenditure and governance for one month.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Download CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')->action(fn () => $this->csv()),
        ];
    }

    public function csv(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $r = app(OperationsReport::class)->month($this->m());

        return response()->streamDownload(function () use ($r) {
            $out = fopen('php://output', 'w');
            $put = fn (array $row) => fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $row));
            $put(['Officers monthly report', $r['from']->format('F Y')]);
            $put([]);
            $put(['Coverage']);
            foreach (['shift_days' => 'Shift days', 'hours' => 'Hours on duty (minutes)', 'officers' => 'Officers who checked in', 'visits' => 'Visits checked in', 'verified' => 'Verified on site', 'off_site' => 'Off site', 'not_closed' => 'Days not checked out'] as $k => $l) {
                $put([$l, $r['coverage'][$k]]);
            }
            $put([]);
            $put(['Department', 'Open leads', 'New', 'Converted', 'Lost', 'Open tasks', 'Overdue', 'Escalations']);
            foreach ($r['pipelines'] as $p) {
                $put([$p['name'], $p['open'], $p['new'], $p['converted'], $p['lost'], $p['tasks_open'], $p['tasks_overdue'], $p['escalations']]);
            }
            $put([]);
            $metrics = \App\Services\Team\Scorecard::METRICS;
            $put(array_merge(['Officer', 'Score', 'Band'], array_map(fn ($m) => $m[0], array_values($metrics)), ['Transport (R)', 'Cost per verified visit (R)']));
            foreach ($r['team'] as $c) {
                $put(array_merge([$c['user']->name, $c['score'], $c['band'][0]], array_map(fn ($k) => $c['rows'][$k]['actual'], array_keys($metrics)),
                    [$c['extra']['transport'], $c['extra']['cost_per_visit']]));
            }
            $put([]);
            $put(['Expenditure']);
            $put(['Transport budget', $r['expenditure']['budget']['budget'] ?? '']);
            $put(['Transport claimed', $r['expenditure']['transport']]);
            foreach ($r['expenditure']['by_category'] as $k => $v) {
                $put(['  '.$k, $v]);
            }
            $put(['Cost per verified visit', $r['expenditure']['per_visit']]);
            foreach ($r['expenditure']['other'] as $k => $v) {
                $put(['Other: '.$k, $v]);
            }
            $put([]);
            $put(['Daily reports expected', $r['reports']['expected']]);
            $put(['Submitted', $r['reports']['submitted']]);
            $put(['Late', $r['reports']['late']]);
            $put(['Missing', $r['reports']['missing']]);
            fclose($out);
        }, 'officers-report-'.$this->month.'.csv', ['Content-Type' => 'text/csv']);
    }

    protected function getViewData(): array
    {
        return ['r' => app(OperationsReport::class)->month($this->m()), 'm' => $this->m()];
    }
}
