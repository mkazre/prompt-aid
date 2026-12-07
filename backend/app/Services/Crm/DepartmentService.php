<?php

namespace App\Services\Crm;

use App\Models\Crm\Department;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadStatus;
use App\Models\Crm\Task;
use App\Models\ProviderApplication;
use App\Models\Sales\Opportunity;
use App\Models\User;
use App\Services\Sales\Sales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Departments (the blueprint's seven workspaces). Officers see the workspaces they belong to; department heads
 * see theirs; CRM admins and sales managers see every one.
 */
class DepartmentService
{
    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Crm::ready() && Schema::hasTable('crm_departments');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }

    /** Sees every department's workspace. */
    public static function seesAll(?User $u): bool
    {
        return $u && (Crm::can('setup', $u) || Sales::can('manage', $u));
    }

    /** @return list<int> department ids this person belongs to or heads */
    public static function idsFor(?User $u): array
    {
        if (! $u || ! self::ready()) {
            return [];
        }

        return Department::query()->where('is_active', true)
            ->where(fn ($q) => $q->where('head_id', $u->id)->orWhereHas('members', fn ($m) => $m->whereKey($u->id)))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public static function canSee(Department $d, ?User $u): bool
    {
        return $u && Crm::can('view', $u) && (self::seesAll($u) || in_array($d->id, self::idsFor($u), true));
    }

    /** Departments this person may open, in menu order. */
    public static function visibleTo(?User $u)
    {
        $q = Department::query()->where('is_active', true)->orderBy('sort')->orderBy('name');

        return self::seesAll($u) ? $q->get() : $q->whereIn('id', self::idsFor($u) ?: [0])->get();
    }

    /** Heads and CRM managers: who hears about escalations in a department. */
    public static function managersFor(?Department $d)
    {
        $people = Crm::team()->filter(fn (User $u) => Crm::can('manage', $u) && (Crm::can('setup', $u) || Sales::can('manage', $u)));
        if ($d?->head) {
            $people->prepend($d->head);
        }

        return $people->unique('id')->values();
    }

    public function save(Department $d, array $data, ?User $by): Department
    {
        if (! $by || ! Crm::can('setup', $by)) {
            throw ValidationException::withMessages(['name' => 'Only a CRM admin can change departments.']);
        }
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Give the department a name.']);
        }
        if (Department::query()->whereKeyNot($d->id ?? 0)->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => 'There is already a department called '.$name.'.']);
        }
        $segments = array_values(array_intersect((array) ($data['segments'] ?? []), array_keys(Crm::SEGMENTS)));
        // A type of business belongs to one department, so new leads land in exactly one place.
        $taken = Department::query()->whereKeyNot($d->id ?? 0)->get()->flatMap(fn (Department $o) => collect($o->segments ?? [])->intersect($segments)->map(fn ($s) => Crm::SEGMENTS[$s].' ('.$o->name.')'));
        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages(['segments' => 'Already with another department: '.$taken->implode(', ').'.']);
        }
        $head = ! empty($data['head_id']) ? User::query()->find($data['head_id']) : null;
        if ($head && ! Crm::can('view', $head)) {
            throw ValidationException::withMessages(['head_id' => $head->name.' has no CRM access.']);
        }
        $members = User::query()->whereIn('id', array_map('intval', (array) ($data['members'] ?? [])))->get();
        if ($bad = $members->first(fn (User $u) => ! Crm::can('view', $u))) {
            throw ValidationException::withMessages(['members' => $bad->name.' has no CRM access.']);
        }

        return DB::transaction(function () use ($d, $data, $name, $segments, $head, $members) {
            $d->fill([
                'name' => mb_substr($name, 0, 80), 'description' => mb_substr(trim((string) ($data['description'] ?? '')), 0, 255) ?: null,
                'segments' => $segments, 'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($data['color'] ?? '')) ? $data['color'] : ($d->color ?: '#257de0'),
                'head_id' => $head?->id, 'handles_onboarding' => (bool) ($data['handles_onboarding'] ?? false),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : ($d->exists ? $d->is_active : true),
                'sort' => isset($data['sort']) ? (int) $data['sort'] : ($d->sort ?: (int) Department::query()->max('sort') + 1),
            ])->save();
            $d->members()->sync($members->pluck('id')->all());

            return $d->fresh(['members', 'head']);
        });
    }

    /** Figures and lists for a workspace. */
    public function workspace(Department $d): array
    {
        $leads = Lead::query()->where('department_id', $d->id);
        $open = (clone $leads)->open();
        $monthStart = now()->startOfMonth();
        $stages = LeadStatus::query()->orderBy('sort')->get(['id', 'name', 'color']);
        $byStage = (clone $open)->selectRaw('status_id, COUNT(*) as n')->groupBy('status_id')->pluck('n', 'status_id');
        $tasks = Task::query()->where('department_id', $d->id);
        $memberIds = $d->members->pluck('id')->push($d->head_id)->filter()->unique()->values();
        $deals = Opportunity::query()->whereIn('lead_id', (clone $leads)->select('id'));

        $out = [
            'open_leads' => (clone $open)->count(),
            'new_leads' => (clone $leads)->where('created_at', '>=', $monthStart)->count(),
            'converted' => (clone $leads)->where('converted_at', '>=', $monthStart)->count(),
            'stale' => (clone $open)->where(fn ($q) => $q->whereNull('last_contacted_at')->orWhere('last_contacted_at', '<', now()->subDays(14)))->count(),
            'pipeline' => round((float) (clone $deals)->where('status', 'open')->sum('amount'), 2),
            'won_month' => round((float) (clone $deals)->where('status', 'won')->where('closed_at', '>=', $monthStart)->sum('amount'), 2),
            'open_tasks' => (clone $tasks)->open()->count(),
            'overdue' => (clone $tasks)->open()->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString())->count(),
            'escalations' => (clone $tasks)->where('escalation_status', 'open')->count(),
            'done_month' => (clone $tasks)->where('status', 'done')->where('completed_at', '>=', $monthStart)->count(),
            'stages' => $stages->map(fn ($s) => ['name' => $s->name, 'color' => $s->color, 'count' => (int) ($byStage[$s->id] ?? 0)])->all(),
            'recent_leads' => (clone $leads)->with(['status', 'assignee'])->latest('id')->limit(8)->get(),
            'task_list' => (clone $tasks)->open()->with('assignee')
                ->orderByRaw("CASE WHEN escalation_status = 'open' THEN 0 ELSE 1 END")->orderByRaw('due_date IS NULL')->orderBy('due_date')->limit(10)->get(),
            'members' => User::query()->whereIn('id', $memberIds)->orderBy('name')->get()->map(fn (User $u) => [
                'user' => $u, 'head' => $u->id === $d->head_id,
                'leads' => (clone $open)->where('assigned_to', $u->id)->count(),
                'tasks' => (clone $tasks)->open()->where('assignee_id', $u->id)->count(),
                'overdue' => (clone $tasks)->open()->where('assignee_id', $u->id)->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString())->count(),
            ])->all(),
            'onboarding' => null,
        ];
        if ($d->handles_onboarding && Schema::hasColumn('provider_applications', 'intake_at')) {
            $pending = ProviderApplication::query()->whereIn('status', [ProviderApplication::STATUS_SUBMITTED, ProviderApplication::STATUS_UNDER_REVIEW]);
            $out['onboarding'] = [
                'intake' => (clone $pending)->whereNull('intake_at')->count(),
                'verification' => (clone $pending)->whereNotNull('intake_at')->count(),
                'approved_month' => ProviderApplication::query()->where('status', ProviderApplication::STATUS_APPROVED)->where('verified_at', '>=', $monthStart)->count(),
            ];
        }

        return $out;
    }
}
