<?php

namespace App\Services\Hr;

use App\Models\Accounting\Employee;
use App\Models\Hr\Checklist;
use App\Models\Hr\ChecklistTask;
use App\Models\Hr\ChecklistTemplate;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Onboarding and offboarding checklists. Tasks belong to HR, IT / admin, the manager or the employee; the employee and
 * manager tick theirs off in My workspace, HR sees everything under People & talent.
 */
class OnboardingService
{
    public const FILE_DIR = 'hr-onboarding';

    public function start(Employee $e, ChecklistTemplate $t, string $anchorDate, ?User $by): Checklist
    {
        if (Checklist::query()->where('employee_id', $e->id)->where('kind', $t->kind)->where('status', 'open')->exists()) {
            throw ValidationException::withMessages(['template_id' => $e->name.' already has an open '.$t->kind.' checklist.']);
        }
        $anchor = Carbon::parse($anchorDate)->startOfDay();

        $c = DB::transaction(function () use ($e, $t, $anchor, $by) {
            $c = Checklist::query()->create(['employee_id' => $e->id, 'template_id' => $t->id, 'kind' => $t->kind, 'title' => $t->name,
                'anchor_date' => $anchor->toDateString(), 'status' => 'open', 'created_by' => $by?->id]);
            foreach ($t->items as $item) {
                $c->tasks()->create(['title' => $item->title, 'description' => $item->description, 'assignee' => $item->assignee,
                    'due_date' => $anchor->copy()->addDays($item->due_days)->toDateString(), 'requires_upload' => $item->requires_upload, 'sort' => $item->sort]);
            }

            return $c;
        });
        $mine = $c->tasks()->where('assignee', 'employee')->count();
        if ($mine) {
            EssAccess::notifyEmployee($e, $t->kind === 'onboarding' ? 'Welcome! You have '.$mine.' onboarding tasks' : 'Your offboarding tasks',
                'See My workspace → My tasks.', 'info', 'tasks');
        }
        if ($e->manager?->user && $c->tasks()->where('assignee', 'manager')->exists()) {
            EssAccess::notifyUsers(collect([$e->manager->user]), ucfirst($t->kind).': '.$e->name, 'You have tasks for '.$e->name.'. See My workspace → My tasks.', 'tasks');
        }

        return $c;
    }

    public function addTask(Checklist $c, array $d): ChecklistTask
    {
        if ($c->status !== 'open') {
            throw ValidationException::withMessages(['title' => 'This checklist is closed.']);
        }

        return $c->tasks()->create(['title' => $d['title'], 'description' => $d['description'] ?? null, 'assignee' => $d['assignee'] ?? 'hr',
            'due_date' => $d['due_date'] ?? null, 'requires_upload' => (bool) ($d['requires_upload'] ?? false), 'sort' => (int) $c->tasks()->max('sort') + 10]);
    }

    /** Who may tick a task off: HR always; the manager for manager tasks of their reports; the employee for their own. */
    public static function canDo(ChecklistTask $t, ?User $u): bool
    {
        if (! $u || $u->status !== 'active') {
            return false;
        }
        if (EssAccess::isHr($u)) {
            return true;
        }
        $e = $t->checklist?->employee;
        $me = EssAccess::employee($u);
        if (! $e || ! $me) {
            return false;
        }

        return match ($t->assignee) {
            'employee' => $e->id === $me->id,
            'manager' => $e->manager_id === $me->id,
            default => false,
        };
    }

    /** Tasks a self-service user must do: their own (employee) and their reports' (manager). */
    public static function myTasksQuery(?User $u): Builder
    {
        $me = EssAccess::employee($u);
        if (! $me) {
            return ChecklistTask::query()->whereRaw('1 = 0');
        }
        $team = Employee::query()->where('manager_id', $me->id)->pluck('id')->all();

        return ChecklistTask::query()->whereHas('checklist', fn ($query) => $query->where('status', 'open'))
            ->where(fn ($query) => $query
                ->where(fn ($q2) => $q2->where('assignee', 'employee')->whereHas('checklist', fn ($q3) => $q3->where('employee_id', $me->id)))
                ->orWhere(fn ($q2) => $q2->where('assignee', 'manager')->whereHas('checklist', fn ($q3) => $q3->whereIn('employee_id', $team ?: [0]))));
    }

    public function complete(ChecklistTask $t, User $by, ?string $note = null, ?string $storedFile = null, ?string $fileName = null): ChecklistTask
    {
        if (! self::canDo($t, $by)) {
            throw ValidationException::withMessages(['task' => 'This task is not yours to complete.']);
        }
        if ($t->checklist->status !== 'open') {
            throw ValidationException::withMessages(['task' => 'This checklist is closed.']);
        }
        if ($t->requires_upload && ! $storedFile && ! $t->file_path) {
            throw ValidationException::withMessages(['file' => 'Attach the document for this task.']);
        }
        if ($storedFile && $t->file_path && $t->file_path !== $storedFile) {
            Storage::disk('local')->delete($t->file_path);
        }
        $t->update(['done_at' => now(), 'done_by' => $by->id, 'note' => $note ?: $t->note,
            'file_path' => $storedFile ?: $t->file_path, 'file_name' => $storedFile ? ($fileName ?: basename($storedFile)) : $t->file_name]);
        $this->refresh($t->checklist);

        return $t;
    }

    public function reopen(ChecklistTask $t, User $by): ChecklistTask
    {
        if (! self::canDo($t, $by)) {
            throw ValidationException::withMessages(['task' => 'This task is not yours.']);
        }
        $t->update(['done_at' => null, 'done_by' => null]);
        $c = $t->checklist;
        if ($c->status === 'completed') {
            $c->update(['status' => 'open', 'completed_at' => null]);
        }

        return $t;
    }

    private function refresh(Checklist $c): void
    {
        if ($c->status === 'open' && ! $c->tasks()->whereNull('done_at')->exists()) {
            $c->update(['status' => 'completed', 'completed_at' => now()]);
        }
    }

    public function cancel(Checklist $c): void
    {
        $c->update(['status' => 'cancelled']);
    }
}
