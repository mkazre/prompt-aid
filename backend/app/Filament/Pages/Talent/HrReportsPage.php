<?php

namespace App\Filament\Pages\Talent;

use App\Filament\Pages\Payroll\PayrollPage;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Employee;
use App\Models\Hr\DisciplinaryCase;
use App\Models\Hr\Review;
use App\Models\Hr\ReviewCycle;
use App\Services\Hr\HrAnalytics;
use App\Services\Hr\PerformanceService;
use App\Services\Hr\RecruitmentService;
use App\Services\Hr\TrainingService;
use App\Services\Payroll\PayrollCompliance;
use BackedEnum;
use Filament\Actions\Action;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Staff → People & talent → HR reports. Every report is one table (the same rows on screen and in the CSV download):
 * headcount list, joiners & leavers, turnover by department, hiring funnel, training (ATR), discipline register, review ratings.
 */
class HrReportsPage extends PayrollPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = Acc::TALENT_GROUP;

    protected static ?string $navigationLabel = 'HR reports';

    protected static ?string $title = 'HR reports';

    protected static ?string $slug = 'people/reports';

    protected static ?int $navigationSort = 11;

    protected string $view = 'filament.pages.talent.reports';

    #[Url]
    public string $report = 'headcount';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public ?int $cycle = null;

    public static function canAccess(): bool
    {
        return Acc::can('people');
    }

    /** @return array<string, string> the reports this user may see */
    public function reports(): array
    {
        return array_filter([
            'headcount' => Acc::can('hr') ? 'Headcount list' : null,
            'movement' => Acc::can('hr') ? 'Joiners & leavers' : null,
            'turnover' => Acc::can('hr') ? 'Turnover by department' : null,
            'recruitment' => Acc::can('recruit') ? 'Hiring funnel' : null,
            'training' => Acc::can('hr') ? 'Training (ATR)' : null,
            'performance' => Acc::can('hr') ? 'Review ratings' : null,
            'discipline' => Acc::can('cases') ? 'Discipline register' : null,
        ]);
    }

    protected function boot2(): void
    {
        $this->from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from) ? $this->from : now()->subYear()->addDay()->toDateString();
        $this->to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->to) ? $this->to : now()->toDateString();
        if (! array_key_exists($this->report, $this->reports())) {
            $this->report = array_key_first($this->reports()) ?? 'recruitment';
        }
        $this->cycle ??= ReviewCycle::query()->orderByDesc('period_end')->value('id');
    }

    public function updatedReport(): void
    {
        abort_unless(array_key_exists($this->report, $this->reports()), 403);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Download (Excel / CSV)')->icon('heroicon-o-arrow-down-tray')->action(function () {
                $r = $this->data();

                return $this->download(PayrollCompliance::csv($r['head'], array_map(fn ($row) => array_map(fn ($c) => is_array($c) ? $c[0] : $c, $row), $r['rows'])),
                    'hr-'.$this->report.'-'.$this->to.'.csv');
            }),
        ];
    }

    /** @return array{cards: array<string,string>, head: array<int,string>, rows: array<int,array>, note?: string, right?: array<int,int>} */
    public function data(): array
    {
        abort_unless(array_key_exists($this->report, $this->reports()), 403);
        $an = app(HrAnalytics::class);
        $d = fn ($c) => $c?->format('Y-m-d');

        return match ($this->report) {
            'movement' => (function () use ($an, $d) {
                $m = $an->movement($this->from, $this->to);
                $rows = [];
                foreach ($m['joiners'] as $e) {
                    $rows[] = ['Joined', $e->employee_number, $e->name, $e->department?->name, $e->job_title, $d($e->start_date), ''];
                }
                foreach ($m['leavers'] as $e) {
                    $rows[] = ['Left', $e->employee_number, $e->name, $e->department?->name, $e->job_title, $d($e->end_date), Employee::TERMINATION_REASONS[$e->termination_reason] ?? ''];
                }
                usort($rows, fn ($a, $b) => strcmp($a[5], $b[5]));

                return ['cards' => ['Opening headcount' => $m['opening'], 'Joiners' => $m['joiners']->count(), 'Leavers' => $m['leavers']->count(),
                    'Voluntary leavers' => $m['voluntary'], 'Closing headcount' => $m['closing'], 'Turnover' => $m['turnover'].'%'],
                    'head' => ['Movement', 'Employee no.', 'Name', 'Department', 'Job title', 'Date', 'Reason'], 'rows' => $rows,
                    'note' => 'Turnover = leavers ÷ average of opening and closing headcount. Voluntary = resigned, retired or took a voluntary package.'];
            })(),
            'turnover' => (function () use ($an) {
                $rows = array_map(fn ($r) => [$r['department'], $r['headcount'], $r['joiners'], $r['leavers'], $r['turnover'].'%'], $an->byDepartment($this->from, $this->to));

                return ['cards' => [], 'head' => ['Department', 'Headcount at end', 'Joiners', 'Leavers', 'Turnover'], 'rows' => $rows, 'right' => [1, 2, 3, 4]];
            })(),
            'recruitment' => (function () {
                $f = app(RecruitmentService::class)->funnel($this->from, $this->to);
                $rows = array_map(fn ($r) => [$r['source'], $r['applications'], $r['hired'], $r['applications'] ? round($r['hired'] / $r['applications'] * 100, 1).'%' : '—'], $f['by_source']);

                return ['cards' => ['Applications' => $f['applications'], 'Interviewed' => $f['interviewed'], 'Offers' => $f['offers'], 'Hired' => $f['hired'],
                    'Not successful' => $f['rejected'], 'Days to hire (avg)' => $f['days_to_hire'] ?? '—'],
                    'head' => ['Source', 'Applications', 'Hired', 'Hire rate'], 'rows' => $rows, 'right' => [1, 2, 3],
                    'note' => 'Applications received in the period, by where they came from.'];
            })(),
            'training' => (function () use ($d) {
                $t = app(TrainingService::class)->summary($this->from, $this->to);
                $rows = $t['records']->sortBy(fn ($r) => $r->completed_on->toDateString())->map(fn ($r) => [$d($r->completed_on), $r->employee?->employee_number, $r->employee?->name,
                    Employee::RACES[$r->employee?->race] ?? '', Employee::GENDERS[$r->employee?->gender] ?? '', $r->employee?->position?->occupational_level ?? '',
                    $r->course->name, $r->course->nqf_level, (float) $r->course->duration_hours, $r->cost !== null ? number_format((float) $r->cost, 2, '.', '') : ''])->values()->all();

                return ['cards' => ['People trained' => $t['people'], 'Training hours' => $t['hours'], 'Spend' => Acc::money($t['cost'])],
                    'head' => ['Completed', 'Employee no.', 'Name', 'Race', 'Gender', 'Occupational level', 'Course', 'NQF', 'Hours', 'Cost'], 'rows' => $rows, 'right' => [8, 9],
                    'note' => 'Use this for the Annual Training Report (ATR) to your SETA: training completed in the period with the learner\'s EE details.'];
            })(),
            'performance' => (function () {
                $c = $this->cycle ? ReviewCycle::query()->find($this->cycle) : null;
                $rows = $c ? Review::query()->with(['employee.department', 'reviewer'])->where('cycle_id', $c->id)->get()->sortBy(fn ($r) => $r->employee?->name)
                    ->map(fn ($r) => [$r->employee?->name, $r->employee?->department?->name, $r->reviewer?->name, Review::STATUSES[$r->status] ?? $r->status,
                        $r->self_rating, $r->manager_rating, $r->final_rating, $r->acknowledged_at ? 'Yes' : ''])->values()->all() : [];
                $dist = $c ? app(PerformanceService::class)->distribution($c) : null;
                $cards = $dist ? ['Completed' => $dist['completed'].' / '.$dist['total'], 'Average' => $dist['average'] ?? '—'] + collect($dist['buckets'])
                    ->mapWithKeys(fn ($n, $k) => [ReviewCycle::SCALE[$k] => $n])->all() : [];

                return ['cards' => $cards, 'head' => ['Employee', 'Department', 'Manager', 'Status', 'Self', 'Manager rating', 'Final', 'Acknowledged'], 'rows' => $rows, 'right' => [4, 5, 6]];
            })(),
            'discipline' => (function () use ($an, $d) {
                $rows = $an->disciplineRegister($this->from, $this->to)->map(fn ($c) => [$c->reference, $d($c->created_at), $c->employee?->name, $c->employee?->department?->name,
                    DisciplinaryCase::CATEGORIES[$c->category] ?? $c->category, $c->offence, DisciplinaryCase::OUTCOMES[$c->outcome] ?? '', $d($c->warning_expires_on),
                    DisciplinaryCase::APPEAL_OUTCOMES[$c->appeal_outcome] ?? ($c->appeal_lodged_on ? 'Pending' : ''), DisciplinaryCase::STATUSES[$c->status] ?? $c->status])->values()->all();

                return ['cards' => ['Cases opened' => count($rows)], 'head' => ['Ref.', 'Opened', 'Employee', 'Department', 'Category', 'Matter', 'Outcome', 'Warning valid until', 'Appeal', 'Status'], 'rows' => $rows];
            })(),
            default => (function () use ($an, $d) {
                $rows = $an->headcountOn($this->to)->sortBy('name')->map(fn ($e) => [$e->employee_number, $e->name, $e->department?->name, $e->job_title,
                    Employee::EMPLOYMENT_TYPES[$e->employment_type] ?? '', $d($e->start_date), $e->start_date ? round($e->start_date->floatDiffInYears($this->to), 1) : '',
                    Employee::GENDERS[$e->gender] ?? '', $e->date_of_birth ? $e->date_of_birth->diffInYears($this->to) : '', $e->manager?->name])->values()->all();
                $demo = $an->demographics($this->to);

                return ['cards' => ['Headcount' => count($rows), 'Average service' => $demo['avg_tenure'].' years', 'People with disabilities' => $demo['disability']],
                    'head' => ['Employee no.', 'Name', 'Department', 'Job title', 'Type', 'Started', 'Years of service', 'Gender', 'Age', 'Reports to'], 'rows' => $rows, 'right' => [6, 8],
                    'note' => 'Everyone employed on the "to" date.'];
            })(),
        };
    }

    protected function getViewData(): array
    {
        return ['r' => $this->data(), 'cycles' => ReviewCycle::query()->orderByDesc('period_end')->pluck('name', 'id')->all()];
    }
}
