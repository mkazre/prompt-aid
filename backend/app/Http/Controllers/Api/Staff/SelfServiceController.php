<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Models\Accounting\Payslip;
use App\Models\Hr\ExpenseClaim;
use App\Models\Hr\ExpenseClaimLine;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\LeaveType;
use App\Services\Hr\ExpenseClaimService;
use App\Services\Hr\LeaveService;
use App\Support\AppWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Employee self-service in the app for Prompt Aid's own staff (as Staff → Self-service): payslips, leave and
 * expense claims. Everything is pinned to the employee record linked to the signed-in login.
 */
class SelfServiceController extends Controller
{
    private function employee(Request $request): Employee
    {
        $u = $request->user();
        abort_unless($u && AppWorkspace::isStaff($u), 403, 'Self-service is for Prompt Aid staff.');
        $e = Employee::forUser($u);
        abort_unless($e, 403, 'Your login is not linked to an employee record yet. Ask HR to link it.');

        return $e;
    }

    private static function iso($d): ?string
    {
        return $d ? $d->toIso8601String() : null;
    }

    private static function leave(LeaveRequest $r): array
    {
        return ['id' => $r->id, 'type' => $r->type?->name, 'start' => $r->start_date?->toDateString(), 'end' => $r->end_date?->toDateString(),
            'period' => $r->period(), 'days' => (float) $r->days, 'half_day' => (bool) $r->half_day, 'reason' => $r->reason,
            'status' => $r->status, 'status_label' => LeaveRequest::STATUSES[$r->status] ?? $r->status, 'note' => $r->decision_note,
            'can_cancel' => in_array($r->status, ['pending', 'approved'], true) && $r->start_date && $r->start_date->gte(now()->startOfDay())];
    }

    private static function claim(ExpenseClaim $c): array
    {
        return ['id' => $c->id, 'reference' => $c->reference, 'title' => $c->title, 'status' => $c->status, 'status_label' => ExpenseClaim::STATUSES[$c->status] ?? $c->status,
            'total' => (float) $c->total, 'submitted_at' => self::iso($c->submitted_at), 'note' => $c->decision_note,
            'can_submit' => in_array($c->status, ['draft', 'declined'], true) && $c->lines->isNotEmpty(),
            'lines' => $c->lines->map(fn (ExpenseClaimLine $l) => ['date' => $l->date?->toDateString(), 'category' => ExpenseClaim::CATEGORIES[$l->category][0] ?? $l->category,
                'description' => $l->description, 'amount' => (float) $l->amount, 'km' => $l->distance_km !== null ? (float) $l->distance_km : null, 'has_slip' => (bool) $l->receipt_path])->values()];
    }

    /** GET /api/staff/self-service — everything on one screen. */
    public function index(Request $request, LeaveService $leave): JsonResponse
    {
        $e = $this->employee($request);
        $balances = $leave->balances($e)->map(fn ($b) => ['id' => $b['type']->id, 'name' => $b['type']->name, 'tracks' => $b['tracks'],
            'available' => $b['tracks'] ? (float) $b['available'] : null, 'pending' => (float) $b['pending'], 'taken' => (float) $b['taken'],
            'half_days' => (bool) $b['type']->allow_half_days])->values();

        return response()->json([
            'employee' => ['name' => $e->name, 'number' => $e->employee_number, 'job_title' => $e->job_title],
            'payslips' => Payslip::query()->where('employee_id', $e->id)->whereHas('run', fn ($q) => $q->where('status', 'finalised'))->with('run')
                ->get()->sortByDesc(fn ($p) => $p->run?->pay_date)->take(24)
                ->map(fn (Payslip $p) => ['id' => $p->id, 'label' => $p->run?->label(), 'pay_date' => $p->run?->pay_date?->toDateString(),
                    'gross' => (float) $p->gross, 'net' => (float) $p->net])->values(),
            'leave' => ['balances' => $balances,
                'requests' => LeaveRequest::query()->with('type')->where('employee_id', $e->id)->orderByDesc('start_date')->limit(30)->get()->map(fn ($r) => self::leave($r))->values(),
                'types' => LeaveType::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get(['id', 'name', 'allow_half_days'])],
            'claims' => ExpenseClaim::query()->with('lines')->where('employee_id', $e->id)->orderByDesc('id')->limit(30)->get()->map(fn ($c) => self::claim($c))->values(),
            'claim_categories' => collect(ExpenseClaim::CATEGORIES)->map(fn ($c) => $c[0])->all(),
            'mileage_rate' => (float) (AccountingSetting::current()->mileage_rate ?: 4.84),
            'receipt_required_over' => (float) (AccountingSetting::current()->receipt_required_over ?? 0),
        ]);
    }

    /** GET /api/staff/payslips/{id}/link — a 10-minute signed link to the PDF. */
    public function payslipLink(Request $request, int $id): JsonResponse
    {
        $e = $this->employee($request);
        $p = Payslip::query()->where('employee_id', $e->id)->whereHas('run', fn ($q) => $q->where('status', 'finalised'))->findOrFail($id);

        return response()->json(['url' => URL::temporarySignedRoute('app-doc.payslip', now()->addMinutes(10), ['payslip' => $p->id, 'u' => $request->user()->id])]);
    }

    /** POST /api/staff/leave {leave_type_id, start_date, end_date, half_day, reason} */
    public function requestLeave(Request $request, LeaveService $svc): JsonResponse
    {
        $e = $this->employee($request);
        $d = $request->validate([
            'leave_type_id' => ['required', 'integer'], 'start_date' => ['required', 'date'], 'end_date' => ['nullable', 'date'],
            'half_day' => ['nullable', 'boolean'], 'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $r = $svc->request($e, $d, $request->user());

        return response()->json(['message' => 'Leave request sent for approval', 'request' => self::leave($r)], 201);
    }

    /** POST /api/staff/leave/{id}/cancel */
    public function cancelLeave(Request $request, int $id, LeaveService $svc): JsonResponse
    {
        $e = $this->employee($request);
        $r = LeaveRequest::query()->where('employee_id', $e->id)->findOrFail($id);
        $svc->cancel($r, $request->user());

        return response()->json(['message' => 'Leave request cancelled']);
    }

    /**
     * POST /api/staff/claims (multipart): title, submit, lines[i][date|category|description|amount|distance_km], lines[i][receipt]
     * Saves a new claim (and submits it when submit=1).
     */
    public function storeClaim(Request $request, ExpenseClaimService $svc): JsonResponse
    {
        $e = $this->employee($request);
        $request->validate([
            'title' => ['required', 'string', 'max:255'], 'submit' => ['nullable', 'boolean'],
            'lines' => ['required', 'array', 'min:1', 'max:20'], 'lines.*.date' => ['required', 'date'], 'lines.*.category' => ['required', 'string'],
            'lines.*.description' => ['nullable', 'string', 'max:255'], 'lines.*.amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.distance_km' => ['nullable', 'numeric', 'min:0'], 'lines.*.receipt' => ['nullable', 'file', 'max:8192'],
        ]);
        $lines = [];
        foreach ((array) $request->input('lines', []) as $i => $l) {
            [$path, $name] = \App\Support\AppUploads::store($request->file("lines.$i.receipt"));
            $lines[] = ['date' => $l['date'] ?? null, 'category' => $l['category'] ?? 'other', 'description' => $l['description'] ?? null,
                'amount' => $l['amount'] ?? null, 'distance_km' => $l['distance_km'] ?? null, 'receipt_path' => $path, 'receipt_name' => $name];
        }
        $c = $svc->save($e, ['title' => $request->input('title'), 'lines' => $lines]);
        if ($request->boolean('submit')) {
            $c = $svc->submit($c);
        }

        return response()->json(['message' => $request->boolean('submit') ? 'Claim '.$c->reference.' submitted for approval' : 'Claim '.$c->reference.' saved as a draft',
            'claim' => self::claim($c->load('lines'))], 201);
    }

    /** POST /api/staff/claims/{id}/submit */
    public function submitClaim(Request $request, int $id, ExpenseClaimService $svc): JsonResponse
    {
        $e = $this->employee($request);
        $c = ExpenseClaim::query()->where('employee_id', $e->id)->findOrFail($id);
        $c = $svc->submit($c);

        return response()->json(['message' => 'Claim '.$c->reference.' submitted for approval', 'claim' => self::claim($c->load('lines'))]);
    }
}
