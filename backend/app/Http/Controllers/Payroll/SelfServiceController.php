<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Accounting\PrintController;
use App\Http\Controllers\Controller;
use App\Models\Accounting\Employee;
use App\Models\Accounting\Payslip;
use App\Models\Hr\ChangeRequest;
use App\Models\Hr\ExpenseClaimLine;
use App\Models\Hr\LeaveRequest;
use App\Services\Hr\EssAccess;
use App\Services\Payroll\PayrollCompliance;
use App\Services\Payroll\PayslipPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Self-service downloads: an employee's own payslips and tax certificates, and the files attached to leave, expense claims
 * and bank-detail changes (for the employee, their approver and HR only).
 */
class SelfServiceController extends Controller
{
    private function me(): Employee
    {
        $e = EssAccess::employee(Auth::user());
        abort_unless($e && Auth::user()?->status === 'active', 403);

        return $e;
    }

    private function ownSlip(int $payslip): Payslip
    {
        $p = Payslip::query()->with(['employee.department', 'employee.position', 'lines', 'run.taxTable'])->findOrFail($payslip);
        abort_unless($p->employee_id === $this->me()->id && $p->run?->status === 'finalised', 403);

        return $p;
    }

    public function payslip(int $payslip)
    {
        return view('accounting.print.payslips', ['slips' => collect([$this->ownSlip($payslip)]), 'company' => app(PrintController::class)->company()]);
    }

    public function payslipPdf(int $payslip)
    {
        $p = $this->ownSlip($payslip);

        return response(app(PayslipPdf::class)->render($p), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Payslip-'.str_replace(' ', '-', $p->run->label()).'.pdf"']);
    }

    public function certificate(Request $request)
    {
        $me = $this->me();
        $year = (string) $request->query('year', '');
        abort_unless(preg_match('/^\d{4}\/\d{2}$/', $year), 404);
        $certs = collect(app(PayrollCompliance::class)->certificates($year, false))->filter(fn ($c) => $c['employee']->id === $me->id)->values();
        abort_if($certs->isEmpty(), 404, 'No tax certificate for this tax year.');

        return view('payroll.print.certificates', ['certs' => $certs, 'year' => $year, 'interim' => false,
            'company' => app(PrintController::class)->company() + ['settings' => \App\Models\Accounting\AccountingSetting::current()]]);
    }

    public function file(string $kind, int $id)
    {
        if (in_array($kind, ['cv', 'task', 'training'], true)) {
            return $this->talentFile($kind, $id);
        }
        [$employee, $path, $name, $hrOnly] = match ($kind) {
            'leave' => (function () use ($id) {
                $r = LeaveRequest::query()->with('employee')->findOrFail($id);

                return [$r->employee, $r->attachment_path, $r->attachment_name, false];
            })(),
            'receipt' => (function () use ($id) {
                $l = ExpenseClaimLine::query()->with('claim.employee')->findOrFail($id);

                return [$l->claim?->employee, $l->receipt_path, $l->receipt_name, false];
            })(),
            'change' => (function () use ($id) {
                $c = ChangeRequest::query()->with('employee')->findOrFail($id);

                return [$c->employee, $c->attachment_path, 'bank-confirmation', true];
            })(),
            default => abort(404),
        };
        $u = Auth::user();
        abort_unless($u && $u->status === 'active' && $employee, 403);
        $own = $employee->user_id === $u->id;
        abort_unless($own || EssAccess::isHr($u) || (! $hrOnly && EssAccess::canApprove($employee, $u)), 403);
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        $name = $name ?: basename($path);
        if ($ext && ! str_ends_with(strtolower($name), '.'.strtolower($ext))) {
            $name .= '.'.$ext;
        }

        return Storage::disk('local')->response($path, $name);
    }

    /**
     * CVs (recruitment staff and the vacancy's hiring manager / interviewers), onboarding task documents (HR, the employee,
     * their manager) and training certificates (HR, the employee, their manager).
     */
    private function talentFile(string $kind, int $id)
    {
        $u = Auth::user();
        abort_unless($u && $u->status === 'active', 403);
        $me = EssAccess::employee($u);
        if ($kind === 'cv') {
            $a = \App\Models\Hr\JobApplication::query()->with('vacancy')->findOrFail($id);
            $allowed = $u->hasPermission('hr.recruit') || EssAccess::isHr($u)
                || ($me && $a->vacancy?->hiring_manager_id === $me->id)
                || \App\Models\Hr\Interview::query()->where('application_id', $a->id)->where('interviewer_id', $u->id)->exists();
            [$path, $name] = [$a->cv_path, $a->cv_name];
        } else {
            [$employee, $path, $name] = $kind === 'task'
                ? (function () use ($id) {
                    $t = \App\Models\Hr\ChecklistTask::query()->with('checklist.employee')->findOrFail($id);

                    return [$t->checklist?->employee, $t->file_path, $t->file_name];
                })()
                : (function () use ($id) {
                    $r = \App\Models\Hr\TrainingRecord::query()->with('employee')->findOrFail($id);

                    return [$r->employee, $r->certificate_path, $r->certificate_name];
                })();
            $allowed = $employee && (EssAccess::isHr($u) || $employee->user_id === $u->id || ($me && $employee->manager_id === $me->id));
        }
        abort_unless($allowed, 403);
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        $name = $name ?: basename($path);
        if ($ext && ! str_ends_with(strtolower($name), '.'.strtolower($ext))) {
            $name .= '.'.$ext;
        }

        return Storage::disk('local')->response($path, $name);
    }
}
