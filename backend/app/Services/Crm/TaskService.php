<?php

namespace App\Services\Crm;

use App\Filament\Resources\Crm\Tasks\TaskResource;
use App\Models\Crm\Project;
use App\Models\Crm\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tasks: create, assign, move on the board, finish; due-date reminders. */
class TaskService
{
    /** CRM managers, the assignee, and the project team may work on a task. */
    public static function canWork(Task $t, ?User $u): bool
    {
        if (! $u || ! Crm::can('view', $u)) {
            return false;
        }

        return Crm::can('manage', $u) || $t->assignee_id === $u->id || ($t->project && $t->project->isTeamMember($u));
    }

    public function save(Task $t, array $d, ?User $by): Task
    {
        if (trim((string) ($d['title'] ?? '')) === '') {
            throw ValidationException::withMessages(['title' => 'Say what needs doing.']);
        }
        $project = ! empty($d['project_id']) ? Project::query()->find($d['project_id']) : null;
        $manager = $by && Crm::can('manage', $by);
        if (! $by || ! Crm::can('view', $by)) {
            throw ValidationException::withMessages(['title' => 'You have no CRM access.']);
        }
        if ($t->exists && ! $manager && $t->created_by !== $by->id) {
            throw ValidationException::withMessages(['title' => 'Only the person who created this task or a CRM manager can change it.']);
        }
        if ($project && ! $manager && ! $project->isTeamMember($by)) {
            throw ValidationException::withMessages(['project_id' => 'You are not on the team for project '.$project->number.'.']);
        }
        if (! $project && empty($d['contact_id'])) {
            throw ValidationException::withMessages(['project_id' => 'Choose a project or a customer.']);
        }
        if ($project && ! $project->isOpen() && (! $t->exists || $t->project_id !== $project->id)) {
            throw ValidationException::withMessages(['project_id' => 'Project '.$project->number.' is '.mb_strtolower(Project::STATUSES[$project->status]).'.']);
        }
        if (! empty($d['milestone_id']) && (! $project || ! $project->milestones()->whereKey($d['milestone_id'])->exists())) {
            throw ValidationException::withMessages(['milestone_id' => 'That milestone is not on this project.']);
        }
        $assignee = ! empty($d['assignee_id']) ? User::query()->find($d['assignee_id']) : null;
        if ($assignee && ! Crm::can('view', $assignee)) {
            throw ValidationException::withMessages(['assignee_id' => $assignee->name.' has no CRM access.']);
        }
        if (! empty($d['start_date']) && ! empty($d['due_date']) && $d['due_date'] < $d['start_date']) {
            throw ValidationException::withMessages(['due_date' => 'The due date must be on or after the start date.']);
        }
        $before = $t->assignee_id;
        $t->fill([
            'title' => trim($d['title']), 'description' => $d['description'] ?? null, 'project_id' => $project?->id,
            'contact_id' => $project ? $project->contact_id : (int) $d['contact_id'], 'milestone_id' => $d['milestone_id'] ?? null,
            'priority' => array_key_exists($d['priority'] ?? '', Task::PRIORITIES) ? $d['priority'] : 'normal',
            'assignee_id' => $assignee?->id, 'start_date' => $d['start_date'] ?? null, 'due_date' => $d['due_date'] ?? null,
            'estimate_hours' => isset($d['estimate_hours']) && $d['estimate_hours'] !== '' ? round(max((float) $d['estimate_hours'], 0), 2) : null,
            'is_billable' => (bool) ($d['is_billable'] ?? true),
        ]);
        if ($t->isDirty('due_date')) {
            $t->due_notified_at = null;
        }
        if (! $t->exists) {
            $t->status = array_key_exists($d['status'] ?? '', Task::STATUSES) ? $d['status'] : 'todo';
            $t->created_by = $by?->id;
            $t->position = (int) Task::query()->where('status', $t->status)->max('position') + 1;
            $t->completed_at = $t->status === 'done' ? now() : null;
        }
        $t->save();
        if ($assignee && $assignee->id !== $before && $assignee->id !== $by?->id) {
            Crm::notify($assignee, 'Task for you: '.$t->title, collect([$t->context(), $t->due_date ? 'due '.$t->due_date->format('j M') : null])->filter()->implode(' · '),
                TaskResource::getUrl('index', ['search' => $t->title], panel: 'admin'), 'info', 'heroicon-o-clipboard-document-check');
        }
        if ($project && $assignee && ! $project->members()->whereKey($assignee->id)->exists()) {
            $project->members()->attach($assignee->id);
        }

        return $t->fresh(['project', 'assignee']);
    }

    /** Change the column (and order) of a task, from the board or a button. */
    public function move(Task $t, string $status, ?int $beforeId, ?User $by): Task
    {
        if (! array_key_exists($status, Task::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }
        if (! self::canWork($t, $by)) {
            throw ValidationException::withMessages(['status' => 'Only the person doing this task, its project team or a CRM manager can move it.']);
        }
        if ($status === 'done' && $t->timeEntries()->whereNotNull('started_at')->exists()) {
            throw ValidationException::withMessages(['status' => 'Stop the timer on this task first.']);
        }
        DB::transaction(function () use ($t, $status, $beforeId) {
            $ids = Task::query()->where('status', $status)->whereKeyNot($t->id)->orderBy('position')->orderBy('id')->pluck('id')->all();
            $at = $beforeId ? array_search($beforeId, $ids, true) : false;
            array_splice($ids, $at === false ? count($ids) : $at, 0, [$t->id]);
            foreach ($ids as $i => $id) {
                Task::query()->whereKey($id)->update(['position' => $i + 1]);
            }
            if ($t->status !== $status) {
                $t->update(['status' => $status, 'completed_at' => $status === 'done' ? now() : null]);
            }
        });
        $t->refresh();
        if ($status === 'done') {
            $tell = collect([$t->project?->owner, $t->created_by ? User::query()->find($t->created_by) : null])->filter()->reject(fn ($u) => $u->id === $by?->id);
            if ($tell->isNotEmpty()) {
                Crm::notify($tell, 'Task done: '.$t->title, trim(($by?->name ?? '').' · '.$t->context(), ' ·'), TaskResource::getUrl('index', ['search' => $t->title], panel: 'admin'), 'success', 'heroicon-o-check-circle');
            }
        }

        return $t;
    }

    /** Tick (daily): tell assignees about tasks due tomorrow or overdue (once per due date). */
    public function dueTick(): int
    {
        $n = 0;
        Task::query()->open()->whereNotNull('assignee_id')->whereNotNull('due_date')->whereNull('due_notified_at')
            ->whereDate('due_date', '<=', now()->addDay()->toDateString())->with(['assignee', 'project.customer', 'customer'])->limit(500)->get()
            ->each(function (Task $t) use (&$n) {
                $late = $t->isOverdue();
                Crm::notify($t->assignee, ($late ? 'Overdue: ' : 'Due '.($t->due_date->isToday() ? 'today' : 'tomorrow').': ').$t->title, $t->context(),
                    TaskResource::getUrl('index', ['search' => $t->title], panel: 'admin'), $late ? 'danger' : 'warning', 'heroicon-o-clock');
                $t->update(['due_notified_at' => now()]);
                $n++;
            });

        return $n;
    }
}
