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
