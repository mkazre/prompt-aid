<?php

namespace App\Services\Team;

use App\Models\Accounting\Employee;
use App\Models\Crm\Lead;
use App\Models\Crm\Task;
use App\Models\Field\Shift;
use App\Models\Hr\ExpenseClaimLine;
use App\Models\ProviderApplication;
use App\Models\Sales\Visit;
use App\Models\Team\DailyReport;
use App\Models\Team\KpiTarget;
use App\Models\User;
use App\Services\Field\Field;
use App\Services\Field\TransportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Monthly KPI scorecards, worked out from what officers record in the system. Each scored KPI counts as
 * actual ÷ target (capped at 100%); the score is the average of the KPIs that apply that month.
 */
class Scorecard
{
    /** key => [label, default monthly target, unit] */
    public const METRICS = [
        'attendance_days' => ['Days on duty', 20, 'days'],
        'verified_visits' => ['Verified visits (on site)', 60, 'visits'],
        'leads_created' => ['New leads captured', 20, 'leads'],
        'leads_converted' => ['Leads converted', 4, 'leads'],
        'provider_intakes' => ['Provider intakes completed', 4, 'intakes'],
        'tasks_on_time' => ['Tasks completed on time', 80, '%'],
        'reports_on_time' => ['Daily reports on time', 100, '%'],
    ];

    public const BANDS = [85 => ['On track', 'success'], 60 => ['Needs attention', 'warning'], 0 => ['Behind', 'danger']];

    public static function band(?int $score): array
    {
        if ($score === null) {
            return ['No data', 'gray'];
        }
        foreach (self::BANDS as $min => $b) {
            if ($score >= $min) {
                return $b;
            }
        }

        return self::BANDS[0];
    }

    /** Team defaults, then the person's own targets on top. @return array<string, float> */
    public static function targets(?int $userId = null): array
    {
        $out = array_map(fn ($m) => (float) $m[1], self::METRICS);
        $rows = KpiTarget::query()->where(fn ($q) => $q->whereNull('user_id')->when($userId, fn ($w) => $w->orWhere('user_id', $userId)))->get();
        foreach ($rows->whereNull('user_id') as $r) {
            $out[$r->metric] = (float) $r->target;
        }
        if ($userId) {
            foreach ($rows->where('user_id', $userId) as $r) {
                $out[$r->metric] = (float) $r->target;
            }
        }

        return array_intersect_key($out, self::METRICS);
    }

    /** Blank value = remove the person's own target (they follow the team default again). */
    public function setTargets(?int $userId, array $values, User $by): void
    {
        if (! $by->hasPermission(DailyReportService::PERMISSION)) {
            throw ValidationException::withMessages(['targets' => 'Only someone with access to officer reports sets KPI targets.']);
        }
        if ($userId && ! User::query()->whereKey($userId)->exists()) {
            throw ValidationException::withMessages(['user_id' => 'Choose an officer.']);
        }
        DB::transaction(function () use ($userId, $values) {
            foreach (self::METRICS as $key => [$label, , $unit]) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }
                $v = $values[$key];
                $q = KpiTarget::query()->where('metric', $key)->where(fn ($w) => $userId ? $w->where('user_id', $userId) : $w->whereNull('user_id'));
                if ($v === null || $v === '') {
                    if ($userId) {
                        $q->delete();
                    }

                    continue;
                }
                if (! is_numeric($v) || (float) $v <= 0 || ($unit === '%' && (float) $v > 100)) {
                    throw ValidationException::withMessages(["targets.$key" => $label.': enter a number above 0'.($unit === '%' ? ' and at most 100' : '').'.']);
                }
                $row = $q->first() ?? new KpiTarget(['user_id' => $userId, 'metric' => $key]);
                $row->target = round((float) $v, 2);
                $row->save();
            }
        });
    }

    /** Who gets a scorecard: department officers, plus anyone who checked in, visited or reported that month. */
    public static function people(Carbon $month): Collection
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $ids = DB::table('crm_department_members')->pluck('user_id')
            ->merge(Field::ready() ? Shift::query()->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])->pluck('user_id') : [])
            ->merge(Visit::query()->whereBetween('checked_in_at', [$from, $to->copy()->endOfDay()])->pluck('user_id'))
            ->merge(DailyReport::query()->whereBetween('report_date', [$from->toDateString(), $to->toDateString()])->pluck('user_id'))
            ->unique();

        return User::query()->whereIn('id', $ids)->where('status', 'active')->orderBy('name')->get()->filter(fn (User $u) => Field::can($u))->values();
    }

    /** @return array{user: User, rows: array, score: ?int, band: array, extra: array} */
    public function compute(User $u, Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $toDay = $to->copy()->endOfDay();
        $targets = self::targets($u->id);
        $shiftDays = Field::ready() ? Shift::query()->where('user_id', $u->id)->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])->get() : collect();
        $visits = Visit::query()->where('user_id', $u->id)->whereBetween('checked_in_at', [$from, $toDay])->get();

        $tasks = Task::query()->where('assignee_id', $u->id)->whereBetween('completed_at', [$from, $toDay])->get(['id', 'due_date', 'completed_at']);
        $onTime = $tasks->filter(fn (Task $t) => ! $t->due_date || $t->completed_at->toDateString() <= $t->due_date->toDateString())->count();
        $reports = DailyReport::query()->where('user_id', $u->id)->whereBetween('report_date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('status', ['submitted', 'reviewed'])->get();
        $daysWorked = $shiftDays->map(fn (Shift $s) => $s->work_date->toDateString())->unique();
        $reportsOnTime = $reports->filter(fn (DailyReport $r) => ! $r->is_late && $daysWorked->contains($r->report_date->toDateString()))->count();

        $actual = [
            'attendance_days' => $daysWorked->count(),
            'verified_visits' => $visits->where('off_site', false)->count(),
            'leads_created' => Lead::query()->where('created_by', $u->id)->whereBetween('created_at', [$from, $toDay])->count(),
            'leads_converted' => Lead::query()->where('assigned_to', $u->id)->whereBetween('converted_at', [$from, $toDay])->count(),
            'provider_intakes' => Schema::hasColumn('provider_applications', 'intake_by') ? ProviderApplication::query()->where('intake_by', $u->id)->whereBetween('intake_at', [$from, $toDay])->count() : 0,
            'tasks_on_time' => $tasks->isEmpty() ? null : (int) round($onTime / $tasks->count() * 100),
            'reports_on_time' => $daysWorked->isEmpty() ? null : (int) round(min($reportsOnTime, $daysWorked->count()) / $daysWorked->count() * 100),
        ];
        $detail = [
            'tasks_on_time' => $tasks->isEmpty() ? 'No tasks completed' : $onTime.' of '.$tasks->count().' tasks',
            'reports_on_time' => $daysWorked->isEmpty() ? 'No days on duty' : $reportsOnTime.' of '.$daysWorked->count().' days',
        ];

        $rows = [];
        $parts = [];
        foreach (self::METRICS as $key => [$label, , $unit]) {
            $a = $actual[$key];
            $t = $targets[$key];
            $pct = $a === null || $t <= 0 ? null : (int) round(min($a / $t, 1) * 100);
            if ($pct !== null) {
                $parts[] = $pct;
            }
            $rows[$key] = ['label' => $label, 'unit' => $unit, 'actual' => $a, 'target' => $t, 'pct' => $pct, 'detail' => $detail[$key] ?? null];
        }
        $score = $parts ? (int) round(array_sum($parts) / count($parts)) : null;

        $emp = Employee::forUser($u);
        $transport = $emp && TransportService::ready() ? (float) ExpenseClaimLine::query()->whereIn('category', Field::TRANSPORT)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('claim', fn ($q) => $q->where('employee_id', $emp->id)->whereIn('status', TransportService::COUNTED))->sum('amount') : 0.0;

        return ['user' => $u, 'rows' => $rows, 'score' => $score, 'band' => self::band($score), 'extra' => [
            'hours' => (int) $shiftDays->sum(fn (Shift $s) => $s->minutes() ?? 0),
            'off_site' => $visits->where('off_site', true)->count(),
            'escalations' => Task::query()->where('assignee_id', $u->id)->whereBetween('escalated_at', [$from, $toDay])->count(),
            'transport' => round($transport, 2),
            'cost_per_visit' => $actual['verified_visits'] > 0 ? round($transport / $actual['verified_visits'], 2) : null,
        ]];
    }

    /** @return Collection<int, array> */
    public function team(Carbon $month, ?User $only = null): Collection
    {
        $people = $only ? collect([$only]) : self::people($month);

        return $people->map(fn (User $u) => $this->compute($u, $month))->sortByDesc(fn ($c) => $c['score'] ?? -1)->values();
    }
}
