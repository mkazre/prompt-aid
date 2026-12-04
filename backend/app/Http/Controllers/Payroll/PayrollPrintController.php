<?php

namespace App\Http\Controllers\Payroll;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Http\Controllers\Accounting\PrintController;
use App\Http\Controllers\Controller;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Models\Accounting\Payslip;
use App\Models\Hr\EmployeeDocument;
use App\Services\Payroll\PayrollCompliance;
use App\Services\Payroll\PayslipPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Payroll printouts (UI-19, IRP5 / IT3(a), EMP201), payslip PDFs and HR document downloads — payroll access only. */
class PayrollPrintController extends Controller
{
    private function company(): array
    {
        return app(PrintController::class)->company() + ['settings' => AccountingSetting::current()];
    }

    public function document(int $document)
    {
        abort_unless(Acc::can('payroll'), 403);
        $d = EmployeeDocument::query()->findOrFail($document);
        abort_unless(Storage::disk('local')->exists($d->path), 404);

        return Storage::disk('local')->download($d->path, $d->original_name ?: basename($d->path));
    }

    public function payslipPdf(int $payslip)
    {
        abort_unless(Acc::can('payroll'), 403);
        $p = Payslip::query()->with(['employee', 'run', 'lines'])->findOrFail($payslip);

        return response(app(PayslipPdf::class)->render($p), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Payslip-'.str_replace(' ', '-', $p->run->label()).'-'.($p->employee?->employee_number ?? $p->id).'.pdf"']);
    }

    public function ui19(int $employee)
    {
        abort_unless(Acc::can('payroll'), 403);
        $e = Employee::query()->findOrFail($employee);

        return view('payroll.print.ui19', ['d' => app(PayrollCompliance::class)->ui19($e), 'company' => $this->company()]);
    }

    public function certificates(Request $request)
    {
        abort_unless(Acc::can('payroll'), 403);
        $year = (string) $request->query('year', '');
        $certs = collect(app(PayrollCompliance::class)->certificates($year, $request->boolean('interim')));
        if ($request->filled('employee')) {
            $certs = $certs->filter(fn ($c) => $c['employee']->id === (int) $request->query('employee'));
        }
        abort_if($certs->isEmpty(), 404, 'No certificates for this tax year.');

        return view('payroll.print.certificates', ['certs' => $certs->values(), 'year' => $year, 'interim' => $request->boolean('interim'), 'company' => $this->company()]);
    }

    public function emp201(Request $request)
    {
        abort_unless(Acc::can('payroll'), 403);
        $month = (string) $request->query('month', now()->format('Y-m'));
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $month), 404);

        return view('payroll.print.emp201', ['e' => app(PayrollCompliance::class)->emp201($month), 'company' => $this->company()]);
    }
}
