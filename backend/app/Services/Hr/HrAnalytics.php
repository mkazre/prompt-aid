<?php

namespace App\Services\Hr;

use App\Models\Accounting\Employee;
use App\Models\Hr\Checklist;
use App\Models\Hr\ChecklistTask;
use App\Models\Hr\DisciplinaryCase;
use App\Models\Hr\EmployeeDocument;
use App\Models\Hr\Grievance;
use App\Models\Hr\Interview;
use App\Models\Hr\JobApplication;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\Review;
use App\Models\Hr\ReviewCycle;
use App\Models\Hr\Vacancy;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Numbers for the HR dashboard and HR reports: headcount, joiners and leavers, turnover, expiries, pipeline, people matters. */
class HrAnalytics
{
    /** Everyone ever employed (lightweight columns), cached per request. */
    private ?Collection $all = null;

    private function all(): Collection
    {
        return $this->all ??= Employee::query()->with('department')->get();
    }

    public static function employedOn(Employee $e, Carbon $d): bool
    {
        if ($e->start_date && $e->start_date->gt($d)) {
            return false;
        }
        if ($e->end_date) {
            return $e->end_date->gte($d);
        }

        return (bool) $e->is_active;
    }

    public function headcountOn(string|Carbon $date): Collection
    {
        $d = Carbon::parse($date)->startOfDay();

        return $this->all()->filter(fn ($e) => self::employedOn($e, $d))->values();
    }

    /** Joiners and leavers in a period; turnover = leavers ÷ average headcount. */
    public function movement(string $from, string $to): array
    {
        $f = Carbon::parse($from)->startOfDay();
        $t = Carbon::parse($to)->startOfDay();
        $joiners = $this->all()->filter(fn ($e) => $e->start_date && $e->start_date->betweenIncluded($f, $t))->values();
        $leavers = $this->all()->filter(fn ($e) => $e->end_date && $e->end_date->betweenIncluded($f, $t))->values();
        $open = $this->headcountOn($f->copy()->subDay())->count();
        $close = $this->headcountOn($t)->count();
        $avg = ($open + $close) / 2;

        return ['from' => $f, 'to' => $t, 'opening' => $open, 'closing' => $close, 'joiners' => $joiners, 'leavers' => $leavers,
            'turnover' => $avg > 0 ? round($leavers->count() / $avg * 100, 1) : 0.0,
            'reasons' => $leavers->groupBy(fn ($e) => Employee::TERMINATION_REASONS[$e->termination_reason] ?? 'Not given')->map->count()->sortDesc()->all(),
            'voluntary' => $leavers->whereIn('termination_reason', ['03', '06', '16'])->count()];
    }

    /** Monthly opening / joiners / leavers / closing for the last N months (oldest first). */
    public function monthly(int $months = 12, ?string $endMonth = null): array
    {
        $end = Carbon::parse(($endMonth ?: now()->format('Y-m')).'-01');
        $rows = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $s = $end->copy()->subMonths($i)->startOfMonth();
            $m = $this->movement($s->toDateString(), $s->copy()->endOfMonth()->toDateString());
            $rows[] = ['month' => $s->format('M Y'), 'opening' => $m['opening'], 'joiners' => $m['joiners']->count(), 'leavers' => $m['leavers']->count(), 'closing' => $m['closing']];
        }

        return $rows;
    }

    public function byDepartment(string $from, string $to): array
    {
        $now = $this->headcountOn($to);
        $m = $this->movement($from, $to);
        $names = $this->all()->map(fn ($e) => $e->department?->name ?? 'No department')->unique()->sort()->values();

        return $names->map(function ($n) use ($now, $m) {
            $key = fn ($e) => ($e->department?->name ?? 'No department') === $n;
            $hc = $now->filter($key)->count();
            $l = $m['leavers']->filter($key)->count();

            return ['department' => $n, 'headcount' => $hc, 'joiners' => $m['joiners']->filter($key)->count(), 'leavers' => $l,
                'turnover' => $hc + $l > 0 ? round($l / max(($hc + $hc + $l) / 2, 1) * 100, 1) : 0.0];
        })->filter(fn ($r) => $r['headcount'] || $r['joiners'] || $r['leavers'])->values()->all();
    }

    /** Gender, race, age bands, tenure and employment type of the current workforce. */
    public function demographics(?string $asOf = null): array
    {
        $d = Carbon::parse($asOf ?? now());
        $now = $this->headcountOn($d);
        $band = function ($e) use ($d) {
            $age = $e->date_of_birth ? $e->date_of_birth->diffInYears($d) : null;

            return $age === null ? 'Unknown' : ($age < 25 ? 'Under 25' : ($age < 35 ? '25–34' : ($age < 45 ? '35–44' : ($age < 55 ? '45–54' : '55+'))));
        };
        $tenure = function ($e) use ($d) {
            $y = $e->start_date ? $e->start_date->diffInYears($d) : null;

            return $y === null ? 'Unknown' : ($y < 1 ? 'Under 1 year' : ($y < 3 ? '1–2 years' : ($y < 5 ? '3–4 years' : ($y < 10 ? '5–9 years' : '10+ years'))));
        };
        $count = fn (callable $fn, array $order = []) => collect($order)->mapWithKeys(fn ($k) => [$k => 0])->merge($now->groupBy($fn)->map->count())->filter()->all();

        return [
            'total' => $now->count(),
            'gender' => $count(fn ($e) => Employee::GENDERS[$e->gender] ?? 'Not captured'),
            'race' => $count(fn ($e) => Employee::RACES[$e->race] ?? 'Not captured'),
            'age' => $count($band, ['Under 25', '25–34', '35–44', '45–54', '55+', 'Unknown']),
            'tenure' => $count($tenure, ['Under 1 year', '1–2 years', '3–4 years', '5–9 years', '10+ years', 'Unknown']),
            'type' => $count(fn ($e) => Employee::EMPLOYMENT_TYPES[$e->employment_type] ?? 'Permanent'),
            'disability' => $now->where('has_disability', true)->count(),
            'avg_tenure' => round($now->filter(fn ($e) => $e->start_date)->avg(fn ($e) => $e->start_date->floatDiffInYears($d)) ?? 0, 1),
        ];
    }

    /** Dates coming up that need action. @return array<int, array{date:Carbon,employee:Employee,what:string,kind:string}> */
    public function alerts(int $days = 60): array
    {
        $today = now()->startOfDay();
        $limit = $today->copy()->addDays($days);
        $out = [];
        $add = function (?Carbon $date, $e, string $what, string $kind, int $within) use (&$out, $today) {
            if ($date && $date->lte($today->copy()->addDays($within)) && $date->gte($today->copy()->subDays(30))) {
                $out[] = ['date' => $date, 'employee' => $e, 'what' => $what, 'kind' => $kind, 'overdue' => $date->lt($today)];
            }
        };
        foreach ($this->headcountOn($today) as $e) {
            $add($e->probation_end, $e, 'Probation ends', 'probation', 30);
            $add($e->contract_end, $e, 'Fixed-term contract ends', 'contract', $days);
            $add($e->work_permit_expiry, $e, 'Work permit expires', 'permit', $days);
            $add($e->professional_expiry, $e, ($e->professional_body ?: 'Professional').' registration expires', 'registration', $days);
        }
        $docs = EmployeeDocument::query()->with('employee')->whereNotNull('expires_on')->whereDate('expires_on', '<=', $limit->toDateString())
            ->whereDate('expires_on', '>=', $today->copy()->subDays(30)->toDateString())->get();
        foreach ($docs as $doc) {
            if ($doc->employee?->is_active) {
                $add($doc->expires_on, $doc->employee, $doc->title.' expires', 'document', $days);
            }
        }
        foreach (app(TrainingService::class)->expiring($days) as $r) {
            $add($r->expires_on, $r->employee, $r->course->name.' certificate expires', 'training', $days);
        }
        usort($out, fn ($a, $b) => $a['date'] <=> $b['date']);

        return $out;
    }

    /** Birthdays and work anniversaries in the next N days. */
    public function celebrations(int $days = 14): array
    {
        $today = now()->startOfDay();
        $out = [];
        foreach ($this->headcountOn($today) as $e) {
            foreach (['birthday' => $e->date_of_birth, 'anniversary' => $e->start_date] as $kind => $date) {
                if (! $date) {
                    continue;
                }
                $next = $date->copy()->year($today->year);
                if ($next->lt($today)) {
                    $next->addYear();
                }
                if ($next->lte($today->copy()->addDays($days))) {
                    $years = $next->year - $date->year;
                    if ($kind === 'anniversary' && $years < 1) {
                        continue;
                    }
                    $out[] = ['date' => $next, 'employee' => $e, 'kind' => $kind, 'what' => $kind === 'birthday' ? 'Birthday' : $years.' year'.($years === 1 ? '' : 's').' with us'];
                }
            }
        }
        usort($out, fn ($a, $b) => $a['date'] <=> $b['date']);

        return $out;
    }

    public function onLeaveToday(): Collection
    {
        $d = now()->toDateString();

        return LeaveRequest::query()->with(['employee', 'type'])->where('status', 'approved')->whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->get();
    }

    /** Everything the dashboard shows. $cases: include discipline and grievances (confidential). */
    public function dashboard(bool $cases): array
    {
        $today = now();
        $year = $this->movement($today->copy()->subYear()->addDay()->toDateString(), $today->toDateString());
        $openCycles = ReviewCycle::query()->whereIn('status', ['open', 'calibration'])->pluck('id');

        return [
            'headcount' => $year['closing'],
            'joiners' => $year['joiners']->count(),
            'leavers' => $year['leavers']->count(),
            'turnover' => $year['turnover'],
            'demographics' => $this->demographics(),
            'departments' => $this->headcountOn($today)->groupBy(fn ($e) => $e->department?->name ?? 'No department')->map->count()->sortDesc()->all(),
            'monthly' => $this->monthly(12),
            'alerts' => $this->alerts(60),
            'celebrations' => $this->celebrations(14),
            'on_leave' => $this->onLeaveToday(),
            'vacancies' => Vacancy::query()->where('status', 'open')->count(),
            'applicants' => JobApplication::query()->whereIn('stage', JobApplication::ACTIVE)->whereHas('vacancy', fn ($query) => $query->whereIn('status', ['open', 'on_hold']))->count(),
            'new_applicants' => JobApplication::query()->where('stage', 'applied')->count(),
            'interviews' => Interview::query()->with('application.vacancy')->where('status', 'scheduled')->whereBetween('scheduled_at', [$today->copy()->startOfDay(), $today->copy()->addDays(7)->endOfDay()])->orderBy('scheduled_at')->get(),
            'onboarding' => Checklist::query()->where('status', 'open')->count(),
            'overdue_tasks' => ChecklistTask::query()->whereNull('done_at')->whereDate('due_date', '<', $today->toDateString())->whereHas('checklist', fn ($query) => $query->where('status', 'open'))->count(),
            'reviews' => Review::query()->whereIn('cycle_id', $openCycles)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all(),
            'training' => app(TrainingService::class)->matrix()['compliance'],
            'cases' => $cases ? DisciplinaryCase::query()->where('status', '!=', 'closed')->count() : null,
            'warnings' => $cases ? DisciplinaryCase::query()->whereIn('outcome', DisciplinaryCase::WARNINGS)->whereDate('warning_expires_on', '>=', $today->toDateString())
                ->where(fn ($query) => $query->whereNull('appeal_outcome')->orWhere('appeal_outcome', '!=', 'overturned'))->count() : null,
            'grievances' => $cases ? Grievance::query()->whereIn('status', ['lodged', 'investigating'])->count() : null,
        ];
    }

    /** Discipline register for a period (cases opened in it). */
    public function disciplineRegister(string $from, string $to): Collection
    {
        return DisciplinaryCase::query()->with('employee.department')->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)->orderBy('created_at')->get();
    }
}
