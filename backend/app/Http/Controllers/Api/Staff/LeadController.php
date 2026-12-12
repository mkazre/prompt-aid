<?php

namespace App\Http\Controllers\Api\Staff;

use App\Models\Crm\Activity;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadSource;
use App\Models\Crm\LeadStatus;
use App\Models\Crm\Reminder;
use App\Models\Sales\Opportunity;
use App\Models\Sales\Visit;
use App\Services\Crm\ActivityService;
use App\Services\Crm\Crm;
use App\Services\Crm\LeadService;
use App\Services\Sales\Sales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Leads and the sales pipeline in the app. Same rules as Staff → CRM → Leads and Sales → Opportunities:
 * CRM view can read leads and log activity; CRM manage adds, edits, moves and closes leads; deals can be moved and
 * closed by their owner or a sales manager.
 */
class LeadController extends StaffApiController
{
    private function lead(Request $request, int $id): Lead
    {
        $u = $this->me($request);
        abort_unless(Crm::can('view', $u), 403, 'You do not have access to leads.');

        return Lead::query()->with(['status', 'source', 'assignee:id,name', 'department:id,name'])->findOrFail($id);
    }

    private function manage(Request $request): void
    {
        abort_unless(Crm::can('manage', $request->user()), 403, 'Only CRM managers can change leads. Log an activity instead, or ask your manager.');
    }

    public static function row(Lead $l): array
    {
        return [
            'id' => $l->id, 'reference' => $l->reference, 'name' => $l->name, 'company' => $l->company, 'label' => $l->label(),
            'title' => $l->title, 'email' => $l->email, 'phone' => $l->phone, 'website' => $l->website, 'city' => $l->city, 'province' => $l->province,
            'segment' => $l->segment, 'segment_label' => $l->segment ? (Crm::SEGMENTS[$l->segment] ?? $l->segment) : null,
            'value' => $l->value !== null ? (float) $l->value : null,
            'status' => $l->status ? ['id' => $l->status->id, 'name' => $l->status->name, 'color' => $l->status->color] : null,
            'state' => $l->stateLabel(), 'open' => $l->isOpen(), 'lost_reason' => $l->lost_reason,
            'assignee' => $l->assignee ? ['id' => $l->assignee->id, 'name' => $l->assignee->name] : null,
            'department' => $l->department?->name,
            'source' => $l->source?->name,
            'last_contacted_at' => self::iso($l->last_contacted_at), 'created_at' => self::iso($l->created_at),
            'has_location' => $l->lat !== null && $l->lng !== null,
        ];
    }

    private static function activity(Activity $a): array
    {
        return ['id' => $a->id, 'kind' => $a->kind, 'kind_label' => Activity::KINDS[$a->kind] ?? $a->kind, 'summary' => $a->summary, 'body' => $a->body,
            'outcome' => $a->outcome ? (Activity::OUTCOMES[$a->outcome] ?? $a->outcome) : null, 'at' => self::iso($a->occurred_at), 'by' => $a->user?->name];
    }

    /** GET /api/staff/leads/meta */
    public function meta(Request $request): JsonResponse
    {
        $u = $this->me($request);
        abort_unless(Crm::can('view', $u), 403);

        return response()->json([
            'can_manage' => Crm::can('manage', $u),
            'statuses' => LeadStatus::query()->where('is_active', true)->orderBy('sort')->get(['id', 'name', 'color']),
            'sources' => LeadSource::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'segments' => Crm::SEGMENTS, 'provinces' => Crm::PROVINCES,
            'activity_kinds' => collect(Activity::KINDS)->except(['system', 'visit'])->all(), 'activity_outcomes' => Activity::OUTCOMES,
            'pipeline' => Sales::can('view', $u),
            'lost_reasons' => Opportunity::LOST_REASONS,
        ]);
    }

    /** GET /api/staff/leads?filter=mine|open|all&q=&status_id=&page= */
    public function index(Request $request): JsonResponse
    {
        $u = $this->me($request);
        abort_unless(Crm::can('view', $u), 403, 'You do not have access to leads.');
        $filter = (string) $request->query('filter', 'mine');
        $s = trim((string) $request->query('q', ''));
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
        $p = Lead::query()->with(['status', 'source', 'assignee:id,name', 'department:id,name'])
            ->when($filter === 'mine', fn ($q) => $q->where(fn ($w) => $w->where('assigned_to', $u->id)->orWhere('created_by', $u->id))->open())
            ->when($filter === 'open', fn ($q) => $q->open())
            ->when($filter === 'closed', fn ($q) => $q->where(fn ($w) => $w->whereNotNull('contact_id')->orWhere('is_lost', true)))
            ->when($request->integer('status_id'), fn ($q, $id) => $q->where('status_id', $id))
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('company', 'like', $like)->orWhere('name', 'like', $like)
                ->orWhere('reference', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)))
            ->where('is_junk', false)
            ->orderByRaw('last_contacted_at IS NULL DESC')->orderByDesc('id')->paginate(30);

        return response()->json(['data' => collect($p->items())->map(fn (Lead $l) => self::row($l))->values(),
            'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]]);
    }

    /** GET /api/staff/leads/{id} */
    public function show(Request $request, int $id): JsonResponse
    {
        $l = $this->lead($request, $id);
        $u = $request->user();
        $acts = Activity::query()->with('user:id,name')->where('subject_type', 'lead')->where('subject_id', $l->id)->orderByDesc('occurred_at')->orderByDesc('id')->limit(60)->get();
        $reminders = Reminder::query()->where('subject_type', 'lead')->where('subject_id', $l->id)->whereNull('done_at')->orderBy('remind_at')->get();
        $visits = Visit::query()->where('lead_id', $l->id)->with('user:id,name')->orderByDesc('planned_at')->limit(10)->get();
        $deals = Sales::can('view', $u) ? Sales::visible(Opportunity::query())->with('stage')->where('lead_id', $l->id)->latest('id')->get() : collect();

        return response()->json([
            'lead' => self::row($l) + ['description' => $l->description],
            'activities' => $acts->map(fn (Activity $a) => self::activity($a))->values(),
            'reminders' => $reminders->map(fn (Reminder $r) => ['id' => $r->id, 'at' => self::iso($r->remind_at), 'note' => $r->note, 'mine' => $r->user_id === $u->id])->values(),
            'visits' => $visits->map(fn (Visit $v) => ['id' => $v->id, 'at' => self::iso($v->planned_at), 'status' => Visit::STATUSES[$v->displayStatus()] ?? $v->status,
                'purpose' => $v->purpose, 'by' => $v->user?->name, 'outcome' => $v->outcome ? (Visit::OUTCOMES[$v->outcome] ?? null) : null])->values(),
            'deals' => $deals->map(fn (Opportunity $o) => PipelineController::deal($o))->values(),
            'can_manage' => Crm::can('manage', $u),
        ]);
    }

    private static function fields(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'], 'company' => ['nullable', 'string', 'max:160'], 'title' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:30'], 'website' => ['nullable', 'string', 'max:190'],
            'segment' => ['nullable', 'in:'.implode(',', array_keys(Crm::SEGMENTS))], 'city' => ['nullable', 'string', 'max:80'],
            'province' => ['nullable', 'in:'.implode(',', array_keys(Crm::PROVINCES))], 'description' => ['nullable', 'string', 'max:5000'],
            'value' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'status_id' => ['nullable', 'integer', 'exists:crm_lead_statuses,id'],
            'source_id' => ['nullable', 'integer', 'exists:crm_lead_sources,id'], 'consent' => ['nullable', 'boolean'], 'force' => ['nullable', 'boolean'],
        ]);
    }

    /** POST /api/staff/leads — 409 with the possible duplicates unless force=1. */
    public function store(Request $request, LeadService $svc): JsonResponse
    {
        $u = $this->me($request);
        $this->manage($request);
        $d = self::fields($request);
        if (! $request->boolean('force') && ($dupes = $svc->duplicates($d))) {
            return response()->json(['message' => 'This may already be in the system.', 'duplicates' => $dupes], 409);
        }
        $d['status_id'] ??= LeadStatus::query()->where('is_active', true)->orderBy('sort')->value('id');
        $lead = $svc->create($d + ['assigned_to' => $u->id], $u);

        return response()->json(['message' => 'Lead '.$lead->reference.' added', 'lead' => self::row($lead->fresh(['status', 'source', 'assignee', 'department']))], 201);
    }

    /** PUT /api/staff/leads/{id} */
    public function update(Request $request, int $id, LeadService $svc): JsonResponse
    {
        $l = $this->lead($request, $id);
        $this->manage($request);
        $svc->update($l, collect(self::fields($request))->except(['consent', 'force'])->all(), $request->user());

        return response()->json(['message' => 'Lead updated', 'lead' => self::row($l->fresh(['status', 'source', 'assignee', 'department']))]);
    }

    /** POST /api/staff/leads/{id}/move {status_id} */
    public function move(Request $request, int $id, LeadService $svc): JsonResponse
    {
        $l = $this->lead($request, $id);
        $this->manage($request);
        $request->validate(['status_id' => ['required', 'integer']]);
        $l = $svc->move($l, $request->integer('status_id'), null, $request->user());

        return response()->json(['message' => 'Moved to '.$l->status?->name, 'lead' => self::row($l->load(['status', 'source', 'assignee', 'department']))]);
    }

    /** POST /api/staff/leads/{id}/lost {reason} */
    public function lost(Request $request, int $id, LeadService $svc): JsonResponse
    {
        $l = $this->lead($request, $id);
        $this->manage($request);
        $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $svc->markLost($l, (string) $request->input('reason'), $request->user());

        return response()->json(['message' => 'Marked as lost']);
    }

    /** POST /api/staff/leads/{id}/reopen */
    public function reopen(Request $request, int $id, LeadService $svc): JsonResponse
    {
        $l = $this->lead($request, $id);
        $this->manage($request);
        $svc->reopen($l, $request->user());

        return response()->json(['message' => 'Reopened']);
    }

    /** POST /api/staff/leads/{id}/activity {kind, summary, body, outcome, occurred_at, follow_up_at} */
    public function activityStore(Request $request, int $id, ActivityService $svc): JsonResponse
    {
        $l = $this->lead($request, $id);
        $d = $request->validate([
            'kind' => ['required', 'in:note,call,meeting,email'], 'summary' => ['required', 'string', 'max:255'], 'body' => ['nullable', 'string', 'max:5000'],
            'outcome' => ['nullable', 'in:'.implode(',', array_keys(Activity::OUTCOMES))], 'occurred_at' => ['nullable', 'date'],
            'follow_up_at' => ['nullable', 'date', 'after:now'],
        ]);
        $a = $svc->record('lead', $l->id, $d, $request->user());

        return response()->json(['message' => 'Added to the timeline', 'activity' => self::activity($a->load('user:id,name'))], 201);
    }

    /** POST /api/staff/leads/{id}/reminder {remind_at, note} */
    public function reminder(Request $request, int $id, ActivityService $svc): JsonResponse
    {
        $l = $this->lead($request, $id);
        $d = $request->validate(['remind_at' => ['required', 'date'], 'note' => ['required', 'string', 'max:255']]);
        $svc->remind('lead', $l->id, $d + ['user_id' => $request->user()->id], $request->user());

        return response()->json(['message' => 'Reminder set'], 201);
    }

    /** POST /api/staff/reminders/{id}/done */
    public function reminderDone(Request $request, int $id, ActivityService $svc): JsonResponse
    {
        $this->me($request);
        $r = Reminder::query()->findOrFail($id);
        $svc->done($r, $request->user());

        return response()->json(['message' => 'Done']);
    }
}
