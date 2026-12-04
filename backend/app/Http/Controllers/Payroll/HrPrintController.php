<?php

namespace App\Http\Controllers\Payroll;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Support\TalentActions;
use App\Http\Controllers\Accounting\PrintController;
use App\Http\Controllers\Controller;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Models\Hr\DisciplinaryCase;
use App\Models\Hr\JobApplication;
use App\Models\Hr\Review;
use App\Services\Hr\DisciplineService;
use App\Services\Hr\EssAccess;
use App\Services\Hr\PerformanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** HR letters and forms (print / save as PDF from the browser). */
class HrPrintController extends Controller
{
    private function company(): array
    {
        return app(PrintController::class)->company() + ['settings' => AccountingSetting::current()];
    }

    private function active(): void
    {
        abort_unless(Auth::user()?->status === 'active', 403);
    }

    public function offer(int $application)
    {
        $this->active();
        abort_unless(Acc::can('recruit'), 403);
        $a = JobApplication::query()->with(['vacancy.department', 'vacancy.hiringManager', 'vacancy.position'])->findOrFail($application);
        abort_unless($a->offer_salary && ! $a->anonymised_at, 404);

        return view('hr.print.offer', ['a' => $a, 'company' => $this->company()]);
    }

    public function disciplinary(int $case, string $letter)
    {
        $this->active();
        $c = DisciplinaryCase::query()->with('employee.department')->findOrFail($case);
        $me = EssAccess::employee();
        $own = $me && $me->id === $c->employee_id;
        abort_unless(($own && $c->sharedWithEmployee()) || (Acc::can('cases') && ! $own), 403);
        abort_unless($letter === 'notice' ? (bool) $c->notice_issued_at : (bool) $c->outcome, 404);

        return view('hr.print.'.($letter === 'notice' ? 'notice' : 'outcome'), ['c' => $c, 'company' => $this->company(),
            'warnings' => $letter === 'outcome' ? app(DisciplineService::class)->activeWarnings($c->employee, $c->id, $c->outcome_date?->toDateString()) : collect()]);
    }

    public function review(int $review)
    {
        $this->active();
        $r = Review::query()->with(['cycle', 'employee.department', 'reviewer'])->findOrFail($review);
        $me = EssAccess::employee();
        $own = $me && $me->id === $r->employee_id;
        $reviewer = app(PerformanceService::class)->isReviewer($r, Auth::user());
        abort_unless($own || $reviewer || EssAccess::isHr(), 403);

        return view('hr.print.review', ['r' => $r, 'company' => $this->company(), 'detail' => TalentActions::reviewDetail($r, $own && ! EssAccess::isHr() ? 'self' : 'hr')]);
    }

    /** BCEA s42: certificate of service on termination (reason only if the employee asks for it). */
    public function service(Request $request, int $employee)
    {
        $this->active();
        $e = Employee::query()->with(['position', 'department'])->findOrFail($employee);
        $own = EssAccess::employee()?->id === $e->id;
        abort_unless($own || Acc::can('payroll') || Acc::can('hr'), 403);
        abort_unless($e->end_date, 404, 'A certificate of service is issued when employment ends.');
        $salary = $e->salaryHistory()->where('effective_date', '<=', $e->end_date->toDateString())->first();

        return view('hr.print.service', ['e' => $e, 'company' => $this->company(), 'withReason' => $request->boolean('reason'),
            'pay' => $salary ? ['amount' => (float) $salary->new_amount, 'basis' => $salary->pay_basis] : ['amount' => $e->rateAmount(), 'basis' => $e->pay_basis]]);
    }
}
