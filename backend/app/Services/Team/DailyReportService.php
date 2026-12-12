<?php

namespace App\Services\Team;

use App\Models\Accounting\Employee;
use App\Models\Crm\Activity;
use App\Models\Crm\Lead;
use App\Models\Crm\Task;
use App\Models\Field\Shift;
use App\Models\Hr\ExpenseClaimLine;
use App\Models\ProviderApplication;
use App\Models\Sales\Visit;
use App\Models\Setting;
use App\Models\Team\DailyReport;
use App\Models\User;
use App\Services\Crm\Crm;
use App\Services\Field\Field;
use App\Services\Sales\Sales;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Standardised daily activity reports: the officer writes what they achieved, what got in the way, tomorrow's plan and
 * any support needed; the system adds the day's numbers (shift, visits, leads, intakes, tasks, transport). A reviewer
 * signs it off or returns it for more detail.
 */
class DailyReportService
{
    /** Reviews daily reports, sees every scorecard, the monthly report and the operations dashboard; sets KPI targets. */
    public const PERMISSION = 'officer-reports.view';

    /** How many days back an officer may still write (or catch up on) a report. */
    public const BACKFILL_DAYS = 7;

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    public static function canWrite(?User $u): bool
    {
        return $u && $u->status === 'active' && TeamChat::ready() && Field::can($u);
    }

    public static function canReview(?User $u): bool
    {
        return $u && $u->status === 'active' && TeamChat::ready()
            && ($u->hasPermission(self::PERMISSION) || Crm::can('manage', $u) || Sales::can('manage', $u));
    }

    /** "HH:MM": reports submitted after this on the day are late. */
    public static function dueTime(): string
    {
        $t = (string) Setting::get('officer_report_due', '18:00');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : '18:00';
    }

    public static function deadline(Carbon $date): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', self::dueTime()));

        return $date->copy()->startOfDay()->setTime($h, $m);
    }

    public function saveDueTime(string $t, User $by): void
    {
        if (! $by->hasPermission(self::PERMISSION)) {
            $this->fail('due', 'Only someone with access to officer reports changes this.');
        }
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t)) {
            $this->fail('due', 'Use a time like 18:00.');
        }
        Setting::set('officer_report_due', $t);
    }

    /** The day's activity in the system for this person. */
    public static function metrics(User $u, Carbon $date): array
    {
        $day = $date->toDateString();
        $from = $date->copy()->startOfDay();
        $to = $date->copy()->endOfDay();
        $shift = Field::ready() ? Shift::query()->where('user_id', $u->id)->whereDate('work_date', $day)->first() : null;
        $visits = Visit::query()->where('user_id', $u->id)->whereBetween('checked_in_at', [$from, $to])->get();
        $planned = Visit::query()->where('user_id', $u->id)->whereBetween('planned_at', [$from, $to])->count();
        $emp = Employee::forUser($u);
        $transport = $emp && Field::ready() ? (float) ExpenseClaimLine::query()->whereIn('category', Field::TRANSPORT)->whereDate('date', $day)
            ->whereHas('claim', fn ($q) => $q->where('employee_id', $emp->id)->where('status', '!=', 'declined'))->sum('amount') : 0.0;

        return [
            'shift' => $shift ? ['status' => $shift->status, 'start' => $shift->started_at?->format('H:i'), 'end' => $shift->ended_at?->format('H:i'), 'minutes' => $shift->minutes()] : null,
            'visits_planned' => $planned,
            'visits_done' => $visits->whereNotNull('checked_out_at')->count(),
            'visits_on_site' => $visits->where('off_site', false)->count(),
            'visits_off_site' => $visits->where('off_site', true)->count(),
            'visits_by_kind' => $visits->groupBy(fn (Visit $v) => $v->kind ?? 'customer')->map->count()->all(),
            'leads_created' => Lead::query()->where('created_by', $u->id)->whereBetween('created_at', [$from, $to])->count(),
            'lead_contacts' => Activity::query()->where('user_id', $u->id)->where('subject_type', 'lead')->whereIn('kind', ['call', 'meeting', 'email', 'visit'])
                ->whereBetween('occurred_at', [$from, $to])->count(),
            'intakes' => Schema::hasColumn('provider_applications', 'intake_by') ? ProviderApplication::query()->where('intake_by', $u->id)->whereBetween('intake_at', [$from, $to])->count() : 0,
            'tasks_done' => Task::query()->where('assignee_id', $u->id)->whereBetween('completed_at', [$from, $to])->count(),
            'tasks_overdue' => Task::query()->where('assignee_id', $u->id)->whereNull('completed_at')->whereNotNull('due_date')->where('due_date', '<', $day)->count(),
            'transport' => round($transport, 2),
        ];
    }

    /** Readable lines for a metrics snapshot. @return list<array{0: string, 1: string}> */
    public static function describe(?array $m): array
    {
        if (! $m) {
            return [];
        }
        $s = $m['shift'] ?? null;
        $kinds = collect($m['visits_by_kind'] ?? [])->map(fn ($n, $k) => $n.' '.strtolower(Visit::KINDS[$k] ?? $k))->implode(', ');

        return [
            ['Shift', $s ? ($s['start'] ?? '—').' – '.($s['end'] ?? ($s['status'] === 'on_duty' ? 'on duty' : 'not checked out')).($s['minutes'] ? ' · '.Shift::hours($s['minutes']) : '') : 'No check-in'],
            ['Visits', ($m['visits_done'] ?? 0).' done of '.($m['visits_planned'] ?? 0).' planned'.(($m['visits_off_site'] ?? 0) ? ' · '.$m['visits_off_site'].' off site' : '').($kinds ? ' ('.$kinds.')' : '')],
            ['Leads', ($m['leads_created'] ?? 0).' new · '.($m['lead_contacts'] ?? 0).' calls, meetings or emails logged'],
            ['Provider intakes', (string) ($m['intakes'] ?? 0)],
            ['Tasks', ($m['tasks_done'] ?? 0).' completed'.(($m['tasks_overdue'] ?? 0) ? ' · '.$m['tasks_overdue'].' overdue' : '')],
            ['Transport claimed', 'R '.number_format((float) ($m['transport'] ?? 0), 2)],
        ];
    }

    public function forDay(User $u, Carbon $date): ?DailyReport
    {
        return DailyReport::query()->where('user_id', $u->id)->whereDate('report_date', $date->toDateString())->first();
    }

    public function save(User $u, Carbon $date, array $d, bool $submit): DailyReport
    {
        if (! self::canWrite($u)) {
            $this->fail('achievements', 'Daily reports are for field officers and the sales team.');
        }
        $date = $date->copy()->startOfDay();
        if ($date->gt(now()->startOfDay())) {
            $this->fail('report_date', 'You cannot report on a day that has not happened yet.');
        }
        if ($date->lt(now()->startOfDay()->subDays(self::BACKFILL_DAYS))) {
            $this->fail('report_date', 'Reports can be written up to '.self::BACKFILL_DAYS.' days late. Ask your manager about older days.');
        }
        $r = $this->forDay($u, $date) ?? new DailyReport(['user_id' => $u->id, 'report_date' => $date->toDateString(), 'status' => 'draft']);
        if (in_array($r->status, ['submitted', 'reviewed'], true)) {
            $this->fail('achievements', 'This report has been '.($r->status === 'reviewed' ? 'reviewed' : 'submitted').' and can no longer be changed.');
        }
        $clean = fn ($k) => ($v = trim((string) ($d[$k] ?? ''))) !== '' ? mb_substr($v, 0, 5000) : null;
        $fields = ['achievements' => $clean('achievements'), 'challenges' => $clean('challenges'), 'plan_tomorrow' => $clean('plan_tomorrow'), 'support_needed' => $clean('support_needed')];
        TeamChat::guardPersonalData(implode(' ', array_filter($fields)));
        if ($submit && mb_strlen((string) $fields['achievements']) < 10) {
            $this->fail('achievements', 'Say what you did today (at least a sentence).');
        }
        $r->fill($fields);
        $r->metrics = self::metrics($u, $date);
        if ($submit) {
            $wasReturned = $r->status === 'returned';
            $r->fill(['status' => 'submitted', 'submitted_at' => now()]);
            // Late is decided by the first submission; resubmitting after a return does not change it.
            if (! $wasReturned) {
                $r->is_late = now()->gt(self::deadline($date));
            }
        }
        $r->save();
        if ($submit && ($wasReturned ?? false) && $r->reviewed_by) {
            Crm::notify(User::query()->find($r->reviewed_by), $u->name.' updated their daily report', $date->format('D j M'),
                \App\Filament\Pages\Team\DailyReportsPage::getUrl(['date' => $date->toDateString()], panel: 'admin'), 'info', 'heroicon-o-document-text');
        }

        return $r;
    }

    public function review(DailyReport $r, User $by, ?string $note): DailyReport
    {
        $this->checkReviewer($r, $by);
        $r->forceFill(['status' => 'reviewed', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => ($n = trim((string) $note)) !== '' ? mb_substr($n, 0, 2000) : null])->save();
        if ($r->review_note && $r->user) {
            Crm::notify($r->user, 'Your daily report for '.$r->report_date->format('D j M').' was reviewed', mb_strimwidth($r->review_note, 0, 140, '…'),
                \App\Filament\Pages\Team\MyDailyReportPage::getUrl(['date' => $r->report_date->toDateString()], panel: 'admin'), 'success', 'heroicon-o-document-check');
        }

        return $r;
    }

    public function returnForMore(DailyReport $r, User $by, ?string $note): DailyReport
    {
        $this->checkReviewer($r, $by);
        if (mb_strlen(trim((string) $note)) < 5) {
            $this->fail('review_note', 'Say what is missing so the officer can add it.');
        }
        $r->forceFill(['status' => 'returned', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => mb_substr(trim($note), 0, 2000)])->save();
        if ($r->user) {
            Crm::notify($r->user, 'Please add to your daily report for '.$r->report_date->format('D j M'), mb_strimwidth($r->review_note, 0, 140, '…'),
                \App\Filament\Pages\Team\MyDailyReportPage::getUrl(['date' => $r->report_date->toDateString()], panel: 'admin'), 'warning', 'heroicon-o-document-text');
        }

        return $r;
    }

    private function checkReviewer(DailyReport $r, User $by): void
    {
        if (! self::canReview($by)) {
            $this->fail('review_note', 'Only managers review daily reports.');
        }
        if ($r->user_id === $by->id) {
            $this->fail('review_note', 'Someone else reviews your own report.');
        }
        if (! in_array($r->status, ['submitted', 'reviewed'], true)) {
            $this->fail('review_note', 'Only a submitted report can be reviewed.');
        }
    }

    /** Officers who checked in for the day but have not submitted a report for it. */
    public static function missing(Carbon $date): Collection
    {
        if (! Field::ready()) {
            return collect();
        }
        $done = DailyReport::query()->whereDate('report_date', $date->toDateString())->whereIn('status', ['submitted', 'reviewed'])->pluck('user_id');

        return User::query()->whereIn('id', Shift::query()->whereDate('work_date', $date->toDateString())->select('user_id'))
            ->whereNotIn('id', $done)->where('status', 'active')->orderBy('name')->get();
    }

    /** Once a day at the deadline: remind those still missing, and give reviewers the day's position. */
    public function remind(): int
    {
        $today = now()->startOfDay();
        if (now()->lt(self::deadline($today)) || Setting::get('officer_report_reminded') === $today->toDateString()) {
            return 0;
        }
        Setting::set('officer_report_reminded', $today->toDateString());
        $missing = self::missing($today);
        foreach ($missing as $u) {
            Crm::notify($u, 'Your daily report is due', 'Write today\'s report before you finish: what you did, what got in the way, tomorrow\'s plan.',
                \App\Filament\Pages\Team\MyDailyReportPage::getUrl(panel: 'admin'), 'warning', 'heroicon-o-document-text');
        }
        $onDuty = Shift::query()->whereDate('work_date', $today->toDateString())->distinct()->count('user_id');
        if ($onDuty > 0) {
            $reviewers = User::query()->where('status', 'active')->get()->filter(fn (User $u) => $u->hasPermission(self::PERMISSION));
            Crm::notify($reviewers, 'Daily reports: '.($onDuty - $missing->count()).' of '.$onDuty.' in',
                $missing->isEmpty() ? 'Everyone who worked today has reported.' : 'Still to come: '.$missing->pluck('name')->implode(', '),
                \App\Filament\Pages\Team\DailyReportsPage::getUrl(['date' => $today->toDateString()], panel: 'admin'), 'info', 'heroicon-o-document-text');
        }

        return $missing->count();
    }
}
