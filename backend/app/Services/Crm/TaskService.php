<?php

namespace App\Services\Crm;

use App\Filament\Resources\Crm\Tasks\TaskResource;
use App\Models\Crm\Department;
use App\Models\Crm\Project;
use App\Models\Crm\Task;
use App\Models\Crm\TaskComment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Tasks: create, assign, move on the board, finish; due-date reminders; discussion; escalation to management. */
class TaskService
{
    public const FILE_DISK = 'local';

    public const FILE_TYPES = 'pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt';

    /** Days overdue before a task is escalated automatically. */
    public const AUTO_ESCALATE_DAYS = 2;

    /** CRM managers, the assignee, and the project team may work on a task. */
    public static function canWork(Task $t, ?User $u): bool
    {
        if (! $u || ! Crm::can('view', $u)) {
            return false;
        }

        return Crm::can('manage', $u) || $t->assignee_id === $u->id || ($t->project && $t->project->isTeamMember($u));
    }

    /** May read and add to the task's discussion: whoever works on it, its creator, and its department's people. */
    public static function canDiscuss(Task $t, ?User $u): bool
    {
        if (! $u || ! Crm::can('view', $u)) {
            return false;
        }
        if (self::canWork($t, $u) || $t->created_by === $u->id) {
            return true;
        }

        return $t->department_id && DepartmentService::ready() && ($d = Department::query()->find($t->department_id)) && DepartmentService::canSee($d, $u);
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
        $deptId = ! empty($d['department_id']) && DepartmentService::ready() ? (int) $d['department_id'] : null;
        if ($deptId) {
            $dept = Department::query()->find($deptId);
            if (! $dept) {
                throw ValidationException::withMessages(['department_id' => 'Choose a department.']);
            }
            if ($dept->id !== $t->department_id && ! DepartmentService::canSee($dept, $by)) {
                throw ValidationException::withMessages(['department_id' => 'You are not in '.$dept->name.'.']);
            }
        }
        if (! $project && empty($d['contact_id']) && ! $deptId) {
            throw ValidationException::withMessages(['project_id' => 'Choose a project, a customer or a department.']);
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
            'contact_id' => $project ? $project->contact_id : (! empty($d['contact_id']) ? (int) $d['contact_id'] : null), 'milestone_id' => $d['milestone_id'] ?? null,
            'priority' => array_key_exists($d['priority'] ?? '', Task::PRIORITIES) ? $d['priority'] : 'normal',
            'assignee_id' => $assignee?->id, 'start_date' => $d['start_date'] ?? null, 'due_date' => $d['due_date'] ?? null,
            'estimate_hours' => isset($d['estimate_hours']) && $d['estimate_hours'] !== '' ? round(max((float) $d['estimate_hours'], 0), 2) : null,
            'is_billable' => (bool) ($d['is_billable'] ?? true),
        ]);
        if (DepartmentService::ready()) {
            $t->department_id = $deptId;
        }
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
                if ($status === 'done' && $t->escalation_status === 'open') {
                    $t->update(['escalation_status' => 'resolved', 'resolved_at' => now(), 'escalation_response' => $t->escalation_response ?? 'Task finished.']);
                }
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

    // ---------------------------------------------------------------- discussion

    public function comment(Task $t, User $by, ?string $body, UploadedFile|string|null $file = null, ?string $originalName = null): TaskComment
    {
        if (! self::canDiscuss($t, $by)) {
            throw ValidationException::withMessages(['body' => 'You are not part of this task.']);
        }
        $body = trim((string) $body);
        if ($body === '' && ! $file) {
            throw ValidationException::withMessages(['body' => 'Write a message or attach a file.']);
        }
        $path = null;
        if ($file instanceof UploadedFile) {
            $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
            if (! in_array($ext, explode(',', self::FILE_TYPES), true)) {
                throw ValidationException::withMessages(['file' => 'Attach a PDF, picture, Word, Excel, CSV or text file.']);
            }
            if ($file->getSize() > 10 * 1024 * 1024) {
                throw ValidationException::withMessages(['file' => 'Files can be up to 10 MB.']);
            }
            $originalName = mb_substr($file->getClientOriginalName(), 0, 190);
            $path = $file->storeAs('crm-task-files/'.$t->id, Str::uuid().'.'.$ext, self::FILE_DISK);
        } elseif (is_string($file) && $file !== '') {
            if (! str_starts_with($file, 'crm-task-files/') || str_contains($file, '..') || ! in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), explode(',', self::FILE_TYPES), true)) {
                throw ValidationException::withMessages(['file' => 'Attach a PDF, picture, Word, Excel, CSV or text file.']);
            }
            $path = $file; // already stored by the upload field
            $originalName = mb_substr((string) ($originalName ?: basename($file)), 0, 190);
        }
        $c = TaskComment::query()->create(['task_id' => $t->id, 'user_id' => $by->id, 'body' => $body !== '' ? mb_substr($body, 0, 5000) : null,
            'file_path' => $path, 'original_name' => $path ? $originalName : null]);
        // Everyone else on the thread hears about it.
        $ids = collect([$t->assignee_id, $t->created_by])->merge(TaskComment::query()->where('task_id', $t->id)->whereNotNull('user_id')->pluck('user_id'))
            ->filter()->unique()->reject(fn ($id) => $id === $by->id);
        if ($ids->isNotEmpty()) {
            Crm::notify(User::query()->whereIn('id', $ids)->get(), $by->name.' on "'.mb_strimwidth($t->title, 0, 60, '…').'"', mb_strimwidth($body !== '' ? $body : 'Added a file: '.$originalName, 0, 140, '…'),
                TaskResource::getUrl('index', ['search' => $t->title], panel: 'admin'), 'info', 'heroicon-o-chat-bubble-left-right');
        }

        return $c;
    }

    private function note(Task $t, string $text): void
    {
        TaskComment::query()->create(['task_id' => $t->id, 'user_id' => null, 'body' => mb_substr($text, 0, 5000)]);
    }

    // ---------------------------------------------------------------- escalation

    /** The officer raises a delay or a resource problem with management. */
    public function escalate(Task $t, User $by, string $kind, string $reason): Task
    {
        if (! self::canWork($t, $by) && $t->created_by !== $by->id) {
            throw ValidationException::withMessages(['reason' => 'Only the person doing this task (or who set it) can escalate it.']);
        }
        if ($t->isDone()) {
            throw ValidationException::withMessages(['reason' => 'This task is already done.']);
        }
        if ($t->escalation_status === 'open') {
            throw ValidationException::withMessages(['reason' => 'This task is already escalated.']);
        }
        if (! array_key_exists($kind, Task::ESCALATION_KINDS) || $kind === 'overdue') {
            throw ValidationException::withMessages(['kind' => 'Choose what the problem is.']);
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Explain what is holding it up.']);
        }
        $this->raise($t, $kind, $reason, $by);

        return $t->fresh();
    }

    private function raise(Task $t, string $kind, string $reason, ?User $by): void
    {
        $t->forceFill(['escalation_status' => 'open', 'escalation_kind' => $kind, 'escalation_reason' => mb_substr($reason, 0, 3000), 'escalated_by' => $by?->id,
            'escalated_at' => now(), 'escalation_response' => null, 'resolved_by' => null, 'resolved_at' => null])->save();
        if (in_array($t->priority, ['low', 'normal'], true)) {
            $t->forceFill(['priority' => 'high'])->save();
        }
        $this->note($t, 'Escalated'.($by ? ' by '.$by->name : ' automatically').' · '.Task::ESCALATION_KINDS[$kind].': '.$reason);
        $managers = DepartmentService::ready() ? DepartmentService::managersFor($t->department) : Crm::team()->filter(fn (User $u) => Crm::can('manage', $u));
        $managers = $managers->reject(fn (User $u) => $u->id === $by?->id);
        Crm::notify($managers->isNotEmpty() ? $managers : Crm::staff(), 'Escalated: '.$t->title,
            Task::ESCALATION_KINDS[$kind].' · '.($t->assignee?->name ?? 'unassigned').($t->department ? ' · '.$t->department->name : ''),
            TaskResource::getUrl('index', ['filters' => ['escalated' => ['isActive' => true], 'mine' => ['isActive' => false]]], panel: 'admin'), 'danger', 'heroicon-o-exclamation-triangle');
    }

    /** Department head, CRM admin or sales manager, and not the person who raised it. */
    public static function canResolve(Task $t, ?User $u): bool
    {
        if (! $u || $t->escalation_status !== 'open' || ! Crm::can('manage', $u) || ($t->escalated_by && $t->escalated_by === $u->id)) {
            return false;
        }

        return Crm::can('setup', $u) || \App\Services\Sales\Sales::can('manage', $u) || ($t->department && $t->department->head_id === $u->id);
    }

    /** Management answers: optionally a new due date or a different person. */
    public function resolve(Task $t, User $by, string $response, ?string $newDue = null, ?int $assigneeId = null): Task
    {
        if ($t->escalation_status !== 'open') {
            throw ValidationException::withMessages(['response' => 'This task is not escalated.']);
        }
        if (! self::canResolve($t, $by)) {
            throw ValidationException::withMessages(['response' => 'A department head or manager (not the person who raised it) resolves escalations.']);
        }
        $response = trim($response);
        if ($response === '') {
            throw ValidationException::withMessages(['response' => 'Say what was decided.']);
        }
        DB::transaction(function () use ($t, $by, $response, $newDue, $assigneeId) {
            $changes = [];
            if ($newDue) {
                $t->due_date = $newDue;
                $t->due_notified_at = null;
                $changes[] = 'new due date '.\Carbon\Carbon::parse($newDue)->format('j M');
            }
            if ($assigneeId && $assigneeId !== $t->assignee_id) {
                $u = User::query()->find($assigneeId);
                if (! $u || ! Crm::can('view', $u)) {
                    throw ValidationException::withMessages(['assignee_id' => 'That person has no CRM access.']);
                }
                $t->assignee_id = $u->id;
                $changes[] = 'reassigned to '.$u->name;
            }
            $t->forceFill(['escalation_status' => 'resolved', 'escalation_response' => mb_substr($response, 0, 3000), 'resolved_by' => $by->id, 'resolved_at' => now()])->save();
            $this->note($t, 'Resolved by '.$by->name.': '.$response.($changes ? ' ('.implode(', ', $changes).')' : ''));
        });
        $tell = User::query()->whereIn('id', collect([$t->assignee_id, $t->escalated_by])->filter()->unique()->reject(fn ($id) => $id === $by->id))->get();
        if ($tell->isNotEmpty()) {
            Crm::notify($tell, 'Escalation answered: '.$t->title, mb_strimwidth($response, 0, 140, '…'), TaskResource::getUrl('index', ['search' => $t->title], panel: 'admin'), 'success', 'heroicon-o-check-badge');
        }

        return $t->fresh();
    }

    /** Tick (daily): tasks overdue by AUTO_ESCALATE_DAYS go to management by themselves (once). */
    public function autoEscalate(): int
    {
        $n = 0;
        // Not escalated yet, or answered with a new date that has now slipped too.
        Task::query()->open()->whereNotNull('due_date')
            ->where(fn ($q) => $q->whereNull('escalation_status')->orWhere(fn ($r) => $r->where('escalation_status', 'resolved')->whereColumn('resolved_at', '<', 'due_date')))
            ->whereDate('due_date', '<=', now()->subDays(self::AUTO_ESCALATE_DAYS)->toDateString())->with(['assignee', 'department'])->limit(200)->get()
            ->each(function (Task $t) use (&$n) {
                $this->raise($t, 'overdue', 'Overdue since '.$t->due_date->format('j M').' and not finished.', null);
                $n++;
            });

        return $n;
    }

    public static function fileResponse(TaskComment $c)
    {
        abort_unless($c->file_path && Storage::disk(self::FILE_DISK)->exists($c->file_path), 404);

        return Storage::disk(self::FILE_DISK)->response($c->file_path, $c->original_name ?: basename($c->file_path), [
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
