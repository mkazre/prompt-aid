<?php

/*
| Accounting — printable documents for the Staff panel (invoice / bill, contact statement, payslips).
| Required from routes/web.php (before the page-builder catch-all). Access is checked in the controller.
*/

use App\Http\Controllers\Accounting\PrintController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:60,1'])->prefix('accounting-print')->name('accounting.print.')->group(function () {
    Route::get('/{kind}/{id}', [PrintController::class, 'document'])->whereIn('kind', ['invoice', 'bill', 'quote', 'purchase_order', 'credit_note', 'supplier_credit'])->whereNumber('id')->name('document');
    Route::get('/statement/{contact}', [PrintController::class, 'statement'])->whereNumber('contact')->name('statement');
    Route::get('/payslip/{payslip}', [PrintController::class, 'payslip'])->whereNumber('payslip')->name('payslip');
    Route::get('/report/{report}', [PrintController::class, 'report'])->name('report');
    Route::get('/payroll/{run}', [PrintController::class, 'payroll'])->whereNumber('run')->name('payroll');
});

Route::middleware(['auth', 'throttle:60,1'])->prefix('payroll-print')->name('payroll.print.')->group(function () {
    Route::get('/document/{document}', [\App\Http\Controllers\Payroll\PayrollPrintController::class, 'document'])->whereNumber('document')->name('document');
    Route::get('/payslip-pdf/{payslip}', [\App\Http\Controllers\Payroll\PayrollPrintController::class, 'payslipPdf'])->whereNumber('payslip')->name('payslip-pdf');
    Route::get('/ui19/{employee}', [\App\Http\Controllers\Payroll\PayrollPrintController::class, 'ui19'])->whereNumber('employee')->name('ui19');
    Route::get('/certificates', [\App\Http\Controllers\Payroll\PayrollPrintController::class, 'certificates'])->name('certificates');
    Route::get('/emp201', [\App\Http\Controllers\Payroll\PayrollPrintController::class, 'emp201'])->name('emp201');
});

// Employee self-service downloads (own payslips / certificates; leave, claim and bank-change attachments for the owner, approver and HR).
Route::middleware(['auth', 'throttle:60,1'])->prefix('my-hr')->name('ess.')->group(function () {
    Route::get('/payslip/{payslip}', [\App\Http\Controllers\Payroll\SelfServiceController::class, 'payslip'])->whereNumber('payslip')->name('payslip');
    Route::get('/payslip/{payslip}/pdf', [\App\Http\Controllers\Payroll\SelfServiceController::class, 'payslipPdf'])->whereNumber('payslip')->name('payslip-pdf');
    Route::get('/tax-certificate', [\App\Http\Controllers\Payroll\SelfServiceController::class, 'certificate'])->name('certificate');
    Route::get('/file/{kind}/{id}', [\App\Http\Controllers\Payroll\SelfServiceController::class, 'file'])->where('kind', 'leave|receipt|change|cv|task|training')->whereNumber('id')->name('file');
});

// HR letters and forms: offer letter, disciplinary notice / outcome, performance review, certificate of service (access checked in the controller).
Route::middleware(['auth', 'throttle:60,1'])->prefix('hr-print')->name('hr.print.')->group(function () {
    Route::get('/offer/{application}', [\App\Http\Controllers\Payroll\HrPrintController::class, 'offer'])->whereNumber('application')->name('offer');
    Route::get('/case/{case}/{letter}', [\App\Http\Controllers\Payroll\HrPrintController::class, 'disciplinary'])->whereNumber('case')->whereIn('letter', ['notice', 'outcome'])->name('case');
    Route::get('/review/{review}', [\App\Http\Controllers\Payroll\HrPrintController::class, 'review'])->whereNumber('review')->name('review');
    Route::get('/certificate-of-service/{employee}', [\App\Http\Controllers\Payroll\HrPrintController::class, 'service'])->whereNumber('employee')->name('service');
});
