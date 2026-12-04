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
