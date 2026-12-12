<?php

/*
|--------------------------------------------------------------------------
| Mobile app: Prompt Aid's sales and field team, sales agents and business customers
|--------------------------------------------------------------------------
| Loaded inside the auth:sanctum group in routes/api.php. Thin controllers over the same services the /staff and
| /account web pages use, so permissions, POPIA consent and GPS checks are identical.
*/

use App\Http\Controllers\Api\AgentPortalController;
use App\Http\Controllers\Api\BusinessPortalController;
use App\Http\Controllers\Api\Staff\FieldController;
use App\Http\Controllers\Api\Staff\LeadController;
use App\Http\Controllers\Api\Staff\PerformanceController;
use App\Http\Controllers\Api\Staff\PipelineController;
use App\Http\Controllers\Api\Staff\SelfServiceController;
use App\Http\Controllers\Api\Staff\TeamController;
use Illuminate\Support\Facades\Route;

Route::prefix('staff')->middleware('throttle:180,1')->group(function () {
    // Today & field work
    Route::get('/today', [FieldController::class, 'today']);
    Route::get('/visits/history', [FieldController::class, 'history']);
    Route::get('/visit-targets', [FieldController::class, 'targets']);
    Route::post('/consent', [FieldController::class, 'consent'])->middleware('throttle:20,1');
    Route::post('/shift/start', [FieldController::class, 'start'])->middleware('throttle:20,1');
    Route::post('/shift/end', [FieldController::class, 'end'])->middleware('throttle:20,1');
    Route::post('/visits', [FieldController::class, 'plan'])->middleware('throttle:60,1');
    Route::post('/visits/{id}/check-in', [FieldController::class, 'checkIn'])->whereNumber('id')->middleware('throttle:30,1');
    Route::post('/visits/{id}/check-out', [FieldController::class, 'checkOut'])->whereNumber('id')->middleware('throttle:30,1');
    Route::post('/visits/{id}/cancel', [FieldController::class, 'cancel'])->whereNumber('id');
    Route::post('/visits/{id}/transport', [FieldController::class, 'transport'])->whereNumber('id')->middleware('throttle:30,1');

    // Leads & pipeline
    Route::get('/leads/meta', [LeadController::class, 'meta']);
    Route::get('/leads', [LeadController::class, 'index']);
    Route::post('/leads', [LeadController::class, 'store'])->middleware('throttle:30,1');
    Route::get('/leads/{id}', [LeadController::class, 'show'])->whereNumber('id');
    Route::put('/leads/{id}', [LeadController::class, 'update'])->whereNumber('id');
    Route::post('/leads/{id}/move', [LeadController::class, 'move'])->whereNumber('id');
    Route::post('/leads/{id}/lost', [LeadController::class, 'lost'])->whereNumber('id');
    Route::post('/leads/{id}/reopen', [LeadController::class, 'reopen'])->whereNumber('id');
    Route::post('/leads/{id}/activity', [LeadController::class, 'activityStore'])->whereNumber('id');
    Route::post('/leads/{id}/reminder', [LeadController::class, 'reminder'])->whereNumber('id');
    Route::post('/reminders/{id}/done', [LeadController::class, 'reminderDone'])->whereNumber('id');
    Route::get('/pipeline', [PipelineController::class, 'index']);
    Route::get('/deals/{id}', [PipelineController::class, 'show'])->whereNumber('id');
    Route::post('/deals/{id}/move', [PipelineController::class, 'move'])->whereNumber('id');
    Route::post('/deals/{id}/won', [PipelineController::class, 'won'])->whereNumber('id');
    Route::post('/deals/{id}/lost', [PipelineController::class, 'lost'])->whereNumber('id');
    Route::post('/deals/{id}/activity', [PipelineController::class, 'activity'])->whereNumber('id');

    // Team: chat, announcements, daily report
    Route::get('/badges', [TeamController::class, 'badges']);
    Route::get('/chats', [TeamController::class, 'chats']);
    Route::get('/chats/people', [TeamController::class, 'people']);
    Route::post('/chats/direct', [TeamController::class, 'direct']);
    Route::get('/chats/{id}/messages', [TeamController::class, 'messages'])->whereNumber('id');
    Route::post('/chats/{id}/messages', [TeamController::class, 'send'])->whereNumber('id')->middleware('throttle:60,1');
    Route::delete('/messages/{id}', [TeamController::class, 'remove'])->whereNumber('id');
    Route::post('/messages/{id}/flag', [TeamController::class, 'flag'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('/messages/{id}/file-link', [TeamController::class, 'fileLink'])->whereNumber('id');
    Route::get('/announcements', [TeamController::class, 'announcements']);
    Route::post('/announcements/{id}/acknowledge', [TeamController::class, 'acknowledge'])->whereNumber('id');
    Route::get('/daily-report', [TeamController::class, 'dailyReport']);
    Route::post('/daily-report', [TeamController::class, 'saveDailyReport'])->middleware('throttle:30,1');

    // My performance
    Route::get('/performance', [PerformanceController::class, 'show']);

    // Self-service (payslips, leave, claims)
    Route::get('/self-service', [SelfServiceController::class, 'index']);
    Route::get('/payslips/{id}/link', [SelfServiceController::class, 'payslipLink'])->whereNumber('id');
    Route::post('/leave', [SelfServiceController::class, 'requestLeave'])->middleware('throttle:20,1');
    Route::post('/leave/{id}/cancel', [SelfServiceController::class, 'cancelLeave'])->whereNumber('id');
    Route::post('/claims', [SelfServiceController::class, 'storeClaim'])->middleware('throttle:20,1');
    Route::post('/claims/{id}/submit', [SelfServiceController::class, 'submitClaim'])->whereNumber('id');
});

// External sales agents (/account/agent on the website)
Route::prefix('agent')->middleware('throttle:120,1')->group(function () {
    Route::get('/', [AgentPortalController::class, 'index']);
    Route::get('/referrals', [AgentPortalController::class, 'referrals']);
    Route::post('/referrals', [AgentPortalController::class, 'refer'])->middleware('throttle:20,60');
    Route::get('/commission', [AgentPortalController::class, 'commission']);
});

// Business customers (/account/business on the website)
Route::prefix('business')->middleware('throttle:120,1')->group(function () {
    Route::get('/', [BusinessPortalController::class, 'index']);
    Route::get('/documents', [BusinessPortalController::class, 'documents']);
    Route::get('/invoices', [BusinessPortalController::class, 'invoices']);
    Route::get('/invoices/{id}/link', [BusinessPortalController::class, 'invoiceLink'])->whereNumber('id');
    Route::get('/statement-link', [BusinessPortalController::class, 'statementLink']);
    Route::get('/projects', [BusinessPortalController::class, 'projects']);
    Route::get('/credentials', [BusinessPortalController::class, 'credentials']);
    Route::post('/credentials', [BusinessPortalController::class, 'uploadCredential'])->middleware('throttle:20,10');
});
