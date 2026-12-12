<?php

namespace App\Services\Team;

use App\Models\AuditLog;
use App\Models\Crm\Department;
use App\Models\Crm\Lead;
use App\Models\Crm\Task;
use App\Models\Field\Consent;
use App\Models\Field\Shift;
use App\Models\Hr\ExpenseClaim;
use App\Models\Hr\ExpenseClaimLine;
use App\Models\ProviderApplication;
use App\Models\Sales\Visit;
use App\Models\Team\DailyReport;
use App\Models\Team\Flag;
use App\Services\Crm\ProviderGate;
use App\Services\Field\Field;
use App\Services\Field\TransportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/** The executive operations dashboard (today and this month) and the consolidated monthly operations & expenditure report. */
class OperationsReport
{
    public function __construct(private Scorecard $scorecards) {}

    /** Open partnership pipeline per department for the month. */
    public static function pipelines(Carbon $from, Carbon $to): array
    {
        $out = [];
        $depts = Department::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get();
        foreach ($depts->push(null) as $d) {
            $lead = fn () => Lead::query()->when($d, fn ($q) => $q->where('department_id', $d->id), fn ($q) => $q->whereNull('department_id'));
            $task = fn () => Task::query()->when($d, fn ($q) => $q->where('department_id', $d->id), fn ($q) => $q->whereNull('department_id')->whereRaw('1 = 0'));
            $row = [
                'name' => $d?->name ?? 'No department',
                'open' => $lead()->whereNull('contact_id')->where('is_lost', false)->where('is_junk', false)->count(),
                'new' => $lead()->whereBetween('created_at', [$from, $to])->count(),
                'converted' => $lead()->whereBetween('converted_at', [$from, $to])->count(),
                'lost' => $lead()->where('is_lost', true)->whereBetween('updated_at', [$from, $to])->count(),
                'tasks_open' => $d ? $task()->whereNull('completed_at')->count() : 0,
                'tasks_overdue' => $d ? $task()->whereNull('completed_at')->whereNotNull('due_date')->where('due_date', '<', now()->toDateString())->count() : 0,
                'escalations' => $d ? $task()->where('escalation_status', 'open')->count() : 0,
            ];
            if ($d || $row['open'] || $row['new']) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /** Applications waiting at each gate stage, and the month's outcomes. */
    public static function onboarding(Carbon $from, Carbon $to): array
    {
        if (! Schema::hasColumn('provider_applications', 'intake_at')) {
            return ['intake' => 0, 'verification' => 0, 'oldest_days' => null, 'intakes' => 0, 'approved' => 0, 'rejected' => 0];
        }
        $open = ProviderApplication::query()->whereNotIn('status', [ProviderApplication::STATUS_APPROVED, ProviderApplication::STATUS_REJECTED])->get(['id', 'status', 'intake_at', 'created_at']);
        $oldest = $open->min('created_at');

        return [
            'intake' => $open->filter(fn ($a) => ProviderGate::stage($a) === 'intake')->count(),
            'verification' => $open->filter(fn ($a) => ProviderGate::stage($a) === 'verification')->count(),
            'oldest_days' => $oldest ? (int) Carbon::parse($oldest)->diffInDays(now()) : null,
            'intakes' => ProviderApplication::query()->whereBetween('intake_at', [$from, $to])->count(),
            'approved' => ProviderApplication::query()->where('status', ProviderApplication::STATUS_APPROVED)->whereBetween('verified_at', [$from, $to])->count(),
            'rejected' => ProviderApplication::query()->where('status', ProviderApplication::STATUS_REJECTED)->whereBetween('updated_at', [$from, $to])->count(),
        ];
    }

    public static function tasks(Carbon $from, Carbon $to): array
    {
        $done = Task::query()->whereBetween('completed_at', [$from, $to])->get(['due_date', 'completed_at']);
        $onTime = $done->filter(fn ($t) => ! $t->due_date || $t->completed_at->toDateString() <= $t->due_date->toDateString())->count();

        return [
            'created' => Task::query()->whereBetween('created_at', [$from, $to])->count(),
            'completed' => $done->count(),
            'on_time_pct' => $done->isEmpty() ? null : (int) round($onTime / $done->count() * 100),
            'overdue_now' => Task::query()->whereNull('completed_at')->whereNotNull('due_date')->where('due_date', '<', now()->toDateString())->count(),
            'escalated' => Task::query()->whereBetween('escalated_at', [$from, $to])->count(),
            'escalations_open' => Task::query()->where('escalation_status', 'open')->count(),
            'escalations_resolved' => Task::query()->whereBetween('resolved_at', [$from, $to])->count(),
        ];
    }

    /** The executive dashboard: today's field coverage plus the month so far. */
    public function dashboard(): array
    {
        $today = now()->toDateString();
        $from = now()->startOfMonth();
        $to = now()->endOfDay();
        $shifts = Field::ready() ? Shift::query()->with('user:id,name')->whereDate('work_date', $today)->get() : collect();
        $visitsToday = Visit::query()->whereBetween('planned_at', [now()->startOfDay(), $to])->get(['status', 'off_site', 'checked_in_at']);
        $reportsIn = DailyReport::query()->whereDate('report_date', $today)->whereIn('status', ['submitted', 'reviewed'])->count();
        $team = $this->scorecards->team(now());

        return [
            'today' => [
                'on_duty' => $shifts->where('status', 'on_duty')->count(),
                'checked_in' => $shifts->count(),
                'officers' => $shifts->map(fn (Shift $s) => ['name' => $s->user?->name ?? '—', 'status' => $s->status, 'since' => $s->started_at?->format('H:i')])->values(),
                'visits_planned' => $visitsToday->count(),
                'visits_done' => $visitsToday->where('status', 'completed')->count(),
                'visits_on_site_now' => $visitsToday->where('status', 'in_progress')->count(),
                'off_site' => $visitsToday->whereNotNull('checked_in_at')->where('off_site', true)->count(),
                'reports_in' => $reportsIn,
                'reports_due' => DailyReportService::deadline(now())->format('H:i'),
            ],
            'pipelines' => self::pipelines($from, $to),
            'onboarding' => self::onboarding($from, $to),
            'tasks' => self::tasks($from, $to),
            'team' => $team,
            'team_score' => ($s = $team->pluck('score')->filter(fn ($v) => $v !== null)) ->isNotEmpty() ? (int) round($s->avg()) : null,
            'flags_open' => Flag::query()->where('status', 'open')->count(),
            'transport' => TransportService::ready() ? TransportService::budgetFor(now()) : null,
        ];
    }

    /** The consolidated monthly operational and expenditure report. */
    public function month(Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth()->endOfDay();
        $shifts = Field::ready() ? Shift::query()->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])->get() : collect();
        $visits = Visit::query()->whereBetween('checked_in_at', [$from, $to])->get(['kind', 'off_site', 'status', 'user_id']);
        $team = $this->scorecards->team($month);

        // Daily report compliance against days worked.
        $reports = DailyReport::query()->whereBetween('report_date', [$from->toDateString(), $to->toDateString()])->get();
        $worked = $shifts->map(fn (Shift $s) => $s->user_id.'|'.$s->work_date->toDateString())->unique();
        $submitted = $reports->whereIn('status', ['submitted', 'reviewed']);
        $sub = $submitted->map(fn (DailyReport $r) => $r->user_id.'|'.$r->report_date->toDateString());

        // Expenditure: transport against the budget, and the field team's other claims.
        $transport = TransportService::ready() ? app(TransportService::class)->month($month) : null;
        $byCategory = $transport ? $transport['lines']->groupBy('category')->map(fn ($g) => round($g->sum('amount'), 2))->all() : [];
        $verified = $visits->where('off_site', false)->count();
        $userIds = $team->map(fn ($c) => $c['user']->id)->all();
        $other = ExpenseClaimLine::query()->whereNotIn('category', Field::TRANSPORT)->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('claim', fn ($q) => $q->whereIn('status', ['approved', 'paid'])->whereHas('employee', fn ($e) => $e->whereIn('user_id', $userIds)))
            ->get(['category', 'amount'])->groupBy('category')->map(fn ($g) => round($g->sum('amount'), 2))->sortDesc()->all();
        $transportTotal = $transport ? round($transport['lines']->sum('amount'), 2) : 0.0;

        return [
            'from' => $from, 'to' => $to,
            'coverage' => [
                'shift_days' => $shifts->count(),
                'hours' => (int) $shifts->sum(fn (Shift $s) => $s->minutes() ?? 0),
                'not_closed' => $shifts->where('status', 'not_closed')->count(),
                'officers' => $shifts->pluck('user_id')->unique()->count(),
                'visits' => $visits->count(),
                'verified' => $verified,
                'off_site' => $visits->where('off_site', true)->count(),
                'by_kind' => collect(Visit::KINDS)->map(fn ($label, $k) => ['label' => $label, 'n' => $visits->filter(fn ($v) => ($v->kind ?? 'customer') === $k)->count()])->values()->all(),
            ],
            'pipelines' => self::pipelines($from, $to),
            'onboarding' => self::onboarding($from, $to),
            'tasks' => self::tasks($from, $to),
            'team' => $team,
            'reports' => [
                'expected' => $worked->count(),
                'submitted' => $sub->intersect($worked)->count(),
                'late' => $submitted->where('is_late', true)->count(),
                'missing' => $worked->diff($sub)->count(),
                'returned' => $reports->where('status', 'returned')->count(),
            ],
            'expenditure' => [
                'budget' => $transport['budget'] ?? null,
                'transport' => $transportTotal,
                'by_category' => collect($byCategory)->mapWithKeys(fn ($v, $k) => [ExpenseClaim::CATEGORIES[$k][0] ?? $k => $v])->all(),
                'per_visit' => $verified > 0 ? round($transportTotal / $verified, 2) : null,
                'flags' => $transport ? $transport['flags']->count() : 0,
                'people' => $transport['people'] ?? collect(),
                'other' => collect($other)->mapWithKeys(fn ($v, $k) => [ExpenseClaim::CATEGORIES[$k][0] ?? $k => $v])->all(),
            ],
            'governance' => [
                'chat_reviews' => AuditLog::query()->where('auditable_type', TeamChat::AUDIT_TYPE)->where('event', 'reviewed')->whereBetween('created_at', [$from, $to])->count(),
                'flags_raised' => Flag::query()->whereBetween('created_at', [$from, $to])->count(),
                'flags_handled' => Flag::query()->whereBetween('reviewed_at', [$from, $to])->count(),
                'flags_open' => Flag::query()->where('status', 'open')->count(),
                'tracking_views' => AuditLog::query()->where('auditable_type', Field::AUDIT_TYPE)->whereBetween('created_at', [$from, $to])->count(),
                'consents' => Field::ready() ? Consent::query()->whereNull('revoked_at')->where('notice_version', Field::NOTICE_VERSION)->distinct()->count('user_id') : 0,
            ],
        ];
    }
}
