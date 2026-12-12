<?php

namespace App\Http\Controllers\Api\Staff;

use App\Models\Crm\Activity;
use App\Models\Sales\Opportunity;
use App\Models\Sales\Stage;
use App\Services\Crm\ActivityService;
use App\Services\Sales\OpportunityService;
use App\Services\Sales\Sales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The sales pipeline in the app: deals by stage, move stage, won / lost, log activity (as Staff → Sales → Opportunities). */
class PipelineController extends StaffApiController
{
    private function find(Request $request, int $id): Opportunity
    {
        $u = $this->me($request);
        abort_unless(Sales::can('view', $u), 403, 'You do not have access to the sales pipeline.');
        $o = Sales::visible(Opportunity::query(), $u)->with(['stage', 'customer', 'owner:id,name', 'lead'])->find($id);
        abort_unless($o, 404);

        return $o;
    }

    public static function deal(Opportunity $o): array
    {
        return [
            'id' => $o->id, 'number' => $o->number, 'name' => $o->name, 'label' => $o->label(),
            'customer' => $o->customer?->name, 'contact_id' => $o->contact_id, 'lead_id' => $o->lead_id,
            'owner' => $o->owner?->name, 'owner_id' => $o->owner_id,
            'stage' => $o->stage ? ['id' => $o->stage->id, 'name' => $o->stage->name, 'color' => $o->stage->color] : null,
            'amount' => (float) $o->amount, 'probability' => (int) $o->probability, 'weighted' => $o->weighted(),
            'close_date' => $o->close_date?->toDateString(), 'overdue' => $o->isOverdue(), 'days_in_stage' => $o->daysInStage(),
            'status' => $o->status, 'status_label' => Opportunity::STATUSES[$o->status] ?? $o->status,
            'type' => Opportunity::TYPES[$o->type] ?? $o->type, 'next_step' => $o->next_step, 'lost_reason' => $o->lost_reason,
            'approval' => $o->approval_status && $o->approval_status !== 'none' ? (Opportunity::APPROVALS[$o->approval_status] ?? $o->approval_status) : null,
        ];
    }

    /** GET /api/staff/pipeline?scope=mine|team */
    public function index(Request $request): JsonResponse
    {
        $u = $this->me($request);
        abort_unless(Sales::can('view', $u), 403, 'You do not have access to the sales pipeline.');
        $team = $request->query('scope') === 'team' && Sales::can('manage', $u);
        $deals = Opportunity::query()->open()->with(['stage', 'customer', 'owner:id,name'])
            ->when(! $team, fn ($q) => $q->where('owner_id', $u->id))->orderBy('close_date')->get();
        $stages = Stage::query()->where('is_active', true)->where('is_won', false)->where('is_lost', false)->orderBy('sort')->get();

        return response()->json([
            'can_manage' => Sales::can('manage', $u),
            'scope' => $team ? 'team' : 'mine',
            'stages' => $stages->map(fn (Stage $s) => [
                'id' => $s->id, 'name' => $s->name, 'color' => $s->color, 'probability' => (int) $s->probability,
                'total' => round((float) $deals->where('stage_id', $s->id)->sum('amount'), 2),
                'deals' => $deals->where('stage_id', $s->id)->map(fn (Opportunity $o) => self::deal($o))->values(),
            ])->values(),
            'totals' => ['open' => round((float) $deals->sum('amount'), 2), 'weighted' => round((float) $deals->sum(fn ($o) => $o->weighted()), 2), 'count' => $deals->count(),
                'overdue' => $deals->filter(fn ($o) => $o->isOverdue())->count()],
            'lost_reasons' => Opportunity::LOST_REASONS,
        ]);
    }

    /** GET /api/staff/deals/{id} */
    public function show(Request $request, int $id): JsonResponse
    {
        $o = $this->find($request, $id);
        $acts = Activity::query()->with('user:id,name')->where('subject_type', 'opportunity')->where('subject_id', $o->id)
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(60)->get();

        return response()->json([
            'deal' => self::deal($o) + ['description' => $o->description, 'can_edit' => Sales::mayEdit($o, $request->user())],
            'activities' => $acts->map(fn (Activity $a) => ['id' => $a->id, 'kind_label' => Activity::KINDS[$a->kind] ?? $a->kind, 'summary' => $a->summary,
                'body' => $a->body, 'at' => self::iso($a->occurred_at), 'by' => $a->user?->name])->values(),
            'stages' => Stage::query()->where('is_active', true)->where('is_lost', false)->orderBy('sort')->get(['id', 'name', 'is_won']),
        ]);
    }

    /** POST /api/staff/deals/{id}/move {stage_id} */
    public function move(Request $request, int $id, OpportunityService $svc): JsonResponse
    {
        $o = $this->find($request, $id);
        $request->validate(['stage_id' => ['required', 'integer']]);
        $o = $svc->move($o, $request->integer('stage_id'), $request->user());

        return response()->json(['message' => $o->status === 'won' ? 'Deal won. Well done!' : 'Moved to '.$o->stage?->name, 'deal' => self::deal($o->load('stage', 'customer', 'owner'))]);
    }

    /** POST /api/staff/deals/{id}/won {note} */
    public function won(Request $request, int $id, OpportunityService $svc): JsonResponse
    {
        $o = $this->find($request, $id);
        $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $o = $svc->won($o, $request->user(), $request->input('note'));

        return response()->json(['message' => 'Deal won. Well done!', 'deal' => self::deal($o->load('stage', 'customer', 'owner'))]);
    }

    /** POST /api/staff/deals/{id}/lost {reason} */
    public function lost(Request $request, int $id, OpportunityService $svc): JsonResponse
    {
        $o = $this->find($request, $id);
        $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $o = $svc->lost($o, (string) $request->input('reason'), $request->user());

        return response()->json(['message' => 'Marked as lost', 'deal' => self::deal($o->load('stage', 'customer', 'owner'))]);
    }

    /** POST /api/staff/deals/{id}/activity {kind, summary, body, follow_up_at} */
    public function activity(Request $request, int $id, ActivityService $svc): JsonResponse
    {
        $o = $this->find($request, $id);
        $d = $request->validate([
            'kind' => ['required', 'in:note,call,meeting,email'], 'summary' => ['required', 'string', 'max:255'], 'body' => ['nullable', 'string', 'max:5000'],
            'follow_up_at' => ['nullable', 'date', 'after:now'],
        ]);
        $svc->record('opportunity', $o->id, $d, $request->user());

        return response()->json(['message' => 'Added to the timeline'], 201);
    }
}
