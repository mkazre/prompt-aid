<?php

namespace App\Services\Crm;

use App\Models\Crm\Project;
use App\Models\Crm\Task;
use App\Models\Crm\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Time on projects: typed in ("1:30", "1.5", "90m") or with a start/stop timer. */
class TimeService
{
    /** "1:30" → 90, "1.5" → 90, "90m" → 90, "2h" → 120. Null when it can't be read. */
    public static function parse(mixed $v): ?int
    {
        $s = strtolower(trim((string) $v));
        if ($s === '') {
            return null;
        }
        if (preg_match('/^(\d{1,3}):([0-5]?\d)$/', $s, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }
        if (preg_match('/^(\d{1,4})\s*m(in)?$/', $s, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/^(\d{1,3}(?:[.,]\d+)?)\s*h?$/', $s, $m)) {
            return (int) round((float) str_replace(',', '.', $m[1]) * 60);
        }

        return null;
    }

    public static function canLog(Project $p, ?Task $t, ?User $u): bool
    {
        if (! $u || ! Crm::can('view', $u)) {
            return false;
        }

        return Crm::can('manage', $u) || $p->isTeamMember($u) || ($t && $t->assignee_id === $u->id);
    }

    /** Resolve project and task from the input, check access. */
    private function target(array $d, ?User $by): array
    {
        $task = ! empty($d['task_id']) ? Task::query()->with('project')->find($d['task_id']) : null;
        $project = $task?->project ?? (! empty($d['project_id']) ? Project::query()->find($d['project_id']) : null);
        if (! $project) {
            throw ValidationException::withMessages(['project_id' => $task ? 'This task is not on a project, so time can\'t be logged on it.' : 'Choose the project.']);
        }
        if ($task && ! empty($d['project_id']) && (int) $d['project_id'] !== $project->id) {
            throw ValidationException::withMessages(['task_id' => 'That task is on another project.']);
        }
        if (! self::canLog($project, $task, $by)) {
            throw ValidationException::withMessages(['project_id' => 'You are not on the team for project '.$project->number.'.']);
        }

        return [$project, $task];
    }

    public function log(array $d, User $by, ?TimeEntry $e = null): TimeEntry
    {
        if ($e?->invoice_id) {
            throw ValidationException::withMessages(['minutes' => 'This time has been invoiced and can\'t be changed.']);
        }
        if ($e && $e->user_id !== $by->id && ! Crm::can('manage', $by)) {
            throw ValidationException::withMessages(['minutes' => 'You can only change your own time.']);
        }
        [$project, $task] = $this->target($d, $by);
        $minutes = is_int($d['minutes'] ?? null) ? $d['minutes'] : self::parse($d['time'] ?? $d['minutes'] ?? null);
        if (! $minutes || $minutes < 1 || $minutes > 24 * 60) {
            throw ValidationException::withMessages(['time' => 'Enter the time as 1:30, 1.5 or 90m (up to 24 hours).']);
        }
        $date = Carbon::parse($d['date'] ?? now())->startOfDay();
        if ($date->gt(now()->endOfDay())) {
            throw ValidationException::withMessages(['date' => 'Time can\'t be logged for a future date.']);
        }
        $user = $e?->user ?? (! empty($d['user_id']) && Crm::can('manage', $by) ? User::query()->find($d['user_id']) : null) ?? $by;
        $billable = $project->billing_type === 'hourly' && ($task?->is_billable ?? true) && (bool) ($d['is_billable'] ?? true);
        $e ??= new TimeEntry;
        $e->fill(['project_id' => $project->id, 'task_id' => $task?->id, 'user_id' => $user->id, 'date' => $date->toDateString(), 'minutes' => $minutes,
            'note' => isset($d['note']) ? mb_substr(trim((string) $d['note']), 0, 255) ?: null : null, 'is_billable' => $billable,
            'hourly_rate' => $e->hourly_rate ?? $project->rate(), 'started_at' => null])->save();
        if ($task && $task->status === 'todo') {
            $task->update(['status' => 'in_progress']);
        }

        return $e;
    }

    public function running(User $u): ?TimeEntry
    {
        return TimeEntry::query()->where('user_id', $u->id)->whereNotNull('started_at')->with(['task', 'project'])->first();
    }

    /** Start a timer (stops any timer you already have running). */
    public function start(array $d, User $by): TimeEntry
    {
        [$project, $task] = $this->target($d, $by);
        if (! $project->isOpen()) {
            throw ValidationException::withMessages(['project_id' => 'Project '.$project->number.' is '.mb_strtolower(Project::STATUSES[$project->status]).'.']);
        }
        if ($r = $this->running($by)) {
            $this->stop($r, $by);
        }
        $e = TimeEntry::query()->create(['project_id' => $project->id, 'task_id' => $task?->id, 'user_id' => $by->id, 'date' => now()->toDateString(), 'minutes' => 0,
            'started_at' => now(), 'is_billable' => $project->billing_type === 'hourly' && ($task?->is_billable ?? true), 'hourly_rate' => $project->rate(),
            'note' => isset($d['note']) ? mb_substr(trim((string) $d['note']), 0, 255) ?: null : null]);
        if ($task && $task->status === 'todo') {
            $task->update(['status' => 'in_progress']);
        }

        return $e;
    }

    public function stop(TimeEntry $e, User $by): TimeEntry
    {
        if (! $e->isRunning()) {
            throw ValidationException::withMessages(['timer' => 'This timer is not running.']);
        }
        if ($e->user_id !== $by->id && ! Crm::can('manage', $by)) {
            throw ValidationException::withMessages(['timer' => 'You can only stop your own timer.']);
        }
        $minutes = max(1, min(24 * 60, (int) ceil($e->started_at->diffInSeconds(now()) / 60)));
        $e->update(['minutes' => $minutes, 'started_at' => null]);

        return $e;
    }

    public function delete(TimeEntry $e, User $by): void
    {
        if ($e->invoice_id) {
            throw ValidationException::withMessages(['entry' => 'This time has been invoiced and can\'t be deleted.']);
        }
        if ($e->user_id !== $by->id && ! Crm::can('manage', $by)) {
            throw ValidationException::withMessages(['entry' => 'You can only delete your own time.']);
        }
        $e->delete();
    }
}
