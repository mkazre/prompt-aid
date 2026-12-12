<?php

namespace App\Http\Controllers\Api\Staff;

use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Crm\Lead;
use App\Models\Field\Shift;
use App\Models\Hr\ExpenseClaim;
use App\Models\Hr\ExpenseClaimLine;
use App\Models\ProviderApplication;
use App\Models\Sales\Territory;
use App\Models\Sales\Visit;
use App\Models\Team\DailyReport;
use App\Services\Field\AttendanceService;
use App\Services\Field\Field;
use App\Services\Field\TransportService;
use App\Services\Sales\VisitService;
use App\Services\Team\DailyReportService;
use App\Services\Team\TeamChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Today" in the app: the shift, today's visits with GPS check-in/out, planning visits and transport claims (as Staff → Sales → My day). */
class FieldController extends StaffApiController
{
    private function mine(Request $request, int $id): Visit
    {
        $v = Visit::query()->with(['customer', 'lead', 'application', 'opportunity'])->find($id);
        abort_unless($v && $v->user_id === $request->user()->id, 404);

        return $v;
    }

    public static function visit(Visit $v, array $claimed = []): array
    {
        $target = $v->target();

        return [
            'id' => $v->id,
            'kind' => $v->kind ?? 'customer',
            'kind_label' => Visit::KINDS[$v->kind ?? 'customer'] ?? 'Customer',
            'place' => $v->placeName(),
            'purpose' => $v->purpose,
            'planned_at' => self::iso($v->planned_at),
            'status' => $v->displayStatus(),
            'status_label' => Visit::STATUSES[$v->displayStatus()] ?? $v->status,
            'checked_in_at' => self::iso($v->checked_in_at),
            'checked_out_at' => self::iso($v->checked_out_at),
            'off_site' => (bool) $v->off_site,
            'distance_m' => $v->check_in_distance !== null ? (int) $v->check_in_distance : null,
            'outcome' => $v->outcome,
            'outcome_label' => $v->outcome ? (Visit::OUTCOMES[$v->outcome] ?? $v->outcome) : null,
            'notes' => $v->notes,
            'next_step' => $v->next_step,
            'minutes_on_site' => $v->minutesOnSite(),
            'has_location' => $target !== null,
            'location' => $target ? ['lat' => $target[0], 'lng' => $target[1]] : null,
            'can_follow_up' => (bool) ($v->contact_id || $v->lead_id),
            'opportunity' => $v->opportunity ? ['id' => $v->opportunity->id, 'name' => $v->opportunity->label()] : null,
            'lead_id' => $v->lead_id,
            'claimed' => in_array($v->id, $claimed, true),
        ];
    }

    private static function shift(?Shift $s): ?array
    {
        return $s ? [
            'id' => $s->id, 'status' => $s->status, 'status_label' => Shift::STATUSES[$s->status] ?? $s->status,
            'started_at' => self::iso($s->started_at), 'ended_at' => self::iso($s->ended_at),
            'minutes' => $s->minutes(), 'hours' => Shift::hours($s->minutes()), 'plan' => $s->plan, 'end_note' => $s->end_note,
        ] : null;
    }

    /** GET /api/staff/today */
    public function today(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $field = Field::ready();
        $q = fn () => Visit::query()->with(['customer', 'opportunity'] + ($field ? [2 => 'lead', 3 => 'application'] : []))->where('user_id', $u->id);
        $claimed = TransportService::ready()
            ? ExpenseClaimLine::query()->whereNotNull('visit_id')->whereIn('visit_id', $q()->where('checked_out_at', '>=', now()->subDays(31)->startOfDay())->select('id'))
                ->whereHas('claim', fn ($c) => $c->where('status', '!=', 'declined'))->pluck('visit_id')->all()
            : [];
        $map = fn ($rows) => $rows->map(fn (Visit $v) => self::visit($v, $claimed))->values();
        $report = null;
        if (TeamChat::ready() && DailyReportService::canWrite($u)) {
            $r = DailyReport::query()->where('user_id', $u->id)->whereDate('report_date', now()->toDateString())->first();
            $report = ['status' => $r?->status ?? 'none', 'due' => DailyReportService::dueTime(), 'late' => now()->gt(DailyReportService::deadline(now()))];
        }
        $rate = (float) (AccountingSetting::current()->mileage_rate ?: 4.84);

        return response()->json([
            'date' => now()->toDateString(),
            'field' => $field,
            'consented' => Field::hasConsent($u),
            'notice' => Field::notice(),
            'shift' => $field ? self::shift(AttendanceService::today($u)) : null,
            'territories' => Territory::query()->where('is_active', true)->whereHas('members', fn ($m) => $m->whereKey($u->id))->pluck('name')->all(),
            'on_site' => ($o = $q()->where('status', 'in_progress')->first()) ? self::visit($o, $claimed) : null,
            'today' => $map($q()->where('status', 'planned')->whereBetween('planned_at', [now()->startOfDay(), now()->endOfDay()])->orderBy('planned_at')->get()),
            'missed' => $map($q()->missed()->where('planned_at', '>=', now()->subDays(14)->startOfDay())->orderByDesc('planned_at')->get()),
            'done' => $map($q()->where('status', 'completed')->where('checked_out_at', '>=', now()->startOfDay())->orderByDesc('checked_out_at')->get()),
            'upcoming' => $map($q()->where('status', 'planned')->where('planned_at', '>', now()->endOfDay())->where('planned_at', '<=', now()->addDays(7)->endOfDay())->orderBy('planned_at')->limit(8)->get()),
            'radius_m' => VisitService::radius(),
            'transport' => TransportService::ready(),
            'mileage_rate' => $rate,
            'daily_report' => $report,
            'kinds' => $field ? Visit::KINDS : ['customer' => 'Customer'],
            'purposes' => Visit::PURPOSES,
            'outcomes' => Visit::OUTCOMES,
            'transport_categories' => collect(Field::TRANSPORT)->mapWithKeys(fn ($c) => [$c => ExpenseClaim::CATEGORIES[$c][0] ?? ucfirst($c)])->all(),
        ]);
    }

    /** GET /api/staff/visits/history — the last 60 days. */
    public function history(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $rows = Visit::query()->with(['customer', 'lead', 'application', 'opportunity'])->where('user_id', $u->id)
            ->where('planned_at', '>=', now()->subDays(60)->startOfDay())->where('planned_at', '<', now()->startOfDay())
            ->orderByDesc('planned_at')->limit(100)->get();
        $claimed = TransportService::ready()
            ? ExpenseClaimLine::query()->whereIn('visit_id', $rows->pluck('id'))->whereHas('claim', fn ($c) => $c->where('status', '!=', 'declined'))->pluck('visit_id')->all() : [];

        return response()->json(['data' => $rows->map(fn (Visit $v) => self::visit($v, $claimed))->values()]);
    }

    /** POST /api/staff/consent {agree} */
    public function consent(Request $request, Field $field): JsonResponse
    {
        $u = $this->me($request);
        $c = $field->consent($u, $request->boolean('agree'));

        return response()->json(['message' => 'Thank you. You can start your day now.', 'consented_at' => self::iso($c->consented_at)]);
    }

    /** POST /api/staff/shift/start {lat, lng, accuracy, plan} */
    public function start(Request $request, AttendanceService $svc): JsonResponse
    {
        $u = $this->me($request);
        $s = $svc->start($u, $request->input('lat'), $request->input('lng'), $request->input('accuracy'), $request->input('plan'));

        return response()->json(['message' => 'On duty since '.$s->started_at->format('H:i').'. Have a good day.', 'shift' => self::shift($s)]);
    }

    /** POST /api/staff/shift/end {lat, lng, accuracy, note} */
    public function end(Request $request, AttendanceService $svc): JsonResponse
    {
        $u = $this->me($request);
        $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $s = $svc->end($u, $request->input('lat'), $request->input('lng'), $request->input('accuracy'), $request->input('note'));

        return response()->json(['message' => 'Day ended at '.$s->ended_at->format('H:i').' · '.Shift::hours($s->minutes()).' on duty. Thank you.', 'shift' => self::shift($s)]);
    }

    /** GET /api/staff/visit-targets?kind=customer|lead|provider&q= — who a visit can be to. */
    public function targets(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $kind = (string) $request->query('kind', 'customer');
        $s = trim((string) $request->query('q', ''));
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
        $rows = match ($kind) {
            'lead' => Lead::query()->open()
                ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('company', 'like', $like)->orWhere('name', 'like', $like)->orWhere('reference', 'like', $like)),
                    fn ($q) => $q->where('assigned_to', $u->id))
                ->orderBy('company')->limit(30)->get()->map(fn (Lead $l) => ['id' => $l->id, 'label' => $l->label(), 'sub' => $l->reference.($l->city ? ' · '.$l->city : '')]),
            'provider' => ProviderApplication::query()->where('status', '!=', ProviderApplication::STATUS_REJECTED)
                ->when($s !== '', fn ($q) => $q->where('business_name', 'like', $like))->latest('id')->limit(30)->get()
                ->map(fn ($a) => ['id' => $a->id, 'label' => $a->business_name ?: ('Application #'.$a->id), 'sub' => trim(ucfirst((string) $a->type).($a->contact_name ? ' · '.$a->contact_name : ''))]),
            default => Contact::query()->whereIn('type', ['customer', 'both'])->where('is_active', true)
                ->when($s !== '', fn ($q) => $q->where('name', 'like', $like))->orderBy('name')->limit(30)->get()
                ->map(fn (Contact $c) => ['id' => $c->id, 'label' => $c->name, 'sub' => $c->city ?? null]),
        };

        return response()->json(['data' => $rows->values()]);
    }

    /** POST /api/staff/visits — plan a visit for myself. */
    public function plan(Request $request, VisitService $svc): JsonResponse
    {
        $u = $this->me($request);
        $d = $request->validate([
            'kind' => ['required', 'string'], 'contact_id' => ['nullable', 'integer'], 'lead_id' => ['nullable', 'integer'],
            'provider_application_id' => ['nullable', 'integer'], 'venue_name' => ['nullable', 'string', 'max:160'],
            'purpose' => ['required', 'string', 'max:160'], 'planned_at' => ['required', 'date'],
        ]);
        $v = $svc->save(new Visit, $d + ['user_id' => $u->id], $u);

        return response()->json(['message' => 'Visit planned', 'visit' => self::visit($v->load(['lead', 'application']))], 201);
    }

    /** POST /api/staff/visits/{id}/check-in {lat, lng, accuracy, save_location} */
    public function checkIn(Request $request, int $id, VisitService $svc): JsonResponse
    {
        $u = $this->me($request);
        $v = $this->mine($request, $id);
        $wasOnDuty = ! Field::ready() || AttendanceService::onDuty($u);
        $v = $svc->checkIn($v, $request->input('lat'), $request->input('lng'), $request->input('accuracy'), $u, $request->boolean('save_location'));
        $started = $wasOnDuty ? '' : ' Your day started now too.';
        $msg = $v->off_site
            ? 'You are about '.number_format((int) $v->check_in_distance).' m from the saved address, so this visit is marked off site. If the address is wrong, ask a manager to update it.'.$started
            : ($v->check_in_distance !== null ? 'On site ('.number_format((int) $v->check_in_distance).' m from the address).'.$started
                : ($v->target() ? 'Location saved for next time.' : 'No saved location yet.').$started);

        return response()->json(['message' => $msg, 'off_site' => (bool) $v->off_site, 'visit' => self::visit($v)]);
    }

    /** POST /api/staff/visits/{id}/check-out {outcome, notes, next_step, follow_up_at, lat, lng} */
    public function checkOut(Request $request, int $id, VisitService $svc): JsonResponse
    {
        $u = $this->me($request);
        $v = $this->mine($request, $id);
        $d = $request->validate([
            'outcome' => ['required', 'string'], 'notes' => ['nullable', 'string', 'max:5000'], 'next_step' => ['nullable', 'string', 'max:255'],
            'follow_up_at' => ['nullable', 'date', 'after:now'], 'lat' => ['nullable', 'numeric'], 'lng' => ['nullable', 'numeric'],
        ]);
        $linked = $v->contact_id || $v->lead_id;
        $v = $svc->checkOut($v, $d, $u);

        return response()->json(['message' => 'Visit done'.($linked ? ' and added to the timeline' : ''), 'visit' => self::visit($v->load(['lead', 'application']))]);
    }

    /** POST /api/staff/visits/{id}/cancel {reason} */
    public function cancel(Request $request, int $id, VisitService $svc): JsonResponse
    {
        $u = $this->me($request);
        $v = $this->mine($request, $id);
        $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $svc->cancel($v, $request->input('reason'), $u);

        return response()->json(['message' => 'Visit cancelled']);
    }

    /** POST /api/staff/visits/{id}/transport (multipart: category, distance_km | amount, description, receipt) */
    public function transport(Request $request, int $id, TransportService $svc): JsonResponse
    {
        $u = $this->me($request);
        abort_unless(TransportService::ready(), 404);
        $v = $this->mine($request, $id);
        $d = $request->validate([
            'category' => ['required', 'in:'.implode(',', Field::TRANSPORT)], 'distance_km' => ['nullable', 'numeric', 'min:0.1', 'max:2000'],
            'amount' => ['nullable', 'numeric', 'min:0.01', 'max:100000'], 'description' => ['nullable', 'string', 'max:255'],
            'receipt' => ['nullable', 'file', 'max:8192'],
        ]);
        [$path, $name] = \App\Support\AppUploads::store($request->file('receipt'), 'hr-receipts', field: 'receipt');
        $claim = $svc->claimForVisit($v, $u, $d + ['receipt_path' => $path, 'receipt_name' => $name]);

        return response()->json(['message' => 'Added to your transport claim ('.$claim->reference.'). Submit it under Me → Expense claims when you are ready.', 'claim_id' => $claim->id]);
    }
}
