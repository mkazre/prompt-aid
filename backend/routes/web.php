<?php

use App\Http\Controllers\Account\AppointmentsController as AccountAppointmentsController;
use App\Http\Controllers\Account\InvoicesController as AccountInvoicesController;
use App\Http\Controllers\Account\OrdersController as AccountOrdersController;
use App\Http\Controllers\Account\PrescriptionsController as AccountPrescriptionsController;
use App\Http\Controllers\Account\ProfileController as AccountProfileController;
use App\Http\Controllers\Account\RecordController as AccountRecordController;
use App\Http\Controllers\Account\ResultsController as AccountResultsController;
use App\Http\Controllers\Account\RidesController as AccountRidesController;
use App\Http\Controllers\Account\SettingsController as AccountSettingsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmergencyResultsController;
use App\Http\Controllers\PageBuilderPreviewController;
use App\Http\Controllers\PageBuilderRenderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PharmacyPageController;
use App\Http\Controllers\RegistrationWizardController;
use App\Http\Controllers\RideTrackingController;
use App\Http\Controllers\ShopPageController;
use App\Http\Controllers\ShuttlePageController;
use App\Http\Controllers\StaticPageController;
use App\Http\Controllers\ThirdPartyPageController;
use App\Http\Controllers\TriageConfigController;
use App\Http\Controllers\WebAppointmentController;
use App\Http\Controllers\WebAuthController;
use App\Http\Controllers\WebRideController;
use Illuminate\Support\Facades\Route;

// Note: /storage/{path} is served by Laravel's own built-in route (the
// 'public' disk's `serve` => true in config/filesystems.php) — no symlink
// needed, works on hosts that block them. See that file for details.

Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/clinics', [PageController::class, 'clinics'])->name('clinics.index');
Route::get('/clinics/{clinic}', [PageController::class, 'clinicShow'])->name('clinics.show');
Route::get('/doctors', [PageController::class, 'doctors'])->name('doctors.index');
// Find care landing pages (one per tab) + virtual consult.
Route::get('/general-practitioners', fn (\Illuminate\Http\Request $r) => app(PageController::class)->doctors($r, 'gp'))->name('care.gp');
Route::get('/dentists', fn (\Illuminate\Http\Request $r) => app(PageController::class)->doctors($r, 'dentists'))->name('care.dentists');
Route::get('/specialists', fn (\Illuminate\Http\Request $r) => app(PageController::class)->doctors($r, 'specialists'))->name('specialists.index');
Route::get('/virtual-consult', fn (\Illuminate\Http\Request $r) => app(PageController::class)->doctors($r, 'video'))->name('virtual-consult');
Route::get('/doctors/{doctor}', [PageController::class, 'doctorShow'])->name('doctors.show');
Route::get('/doctors/{doctor}/slots', [PageController::class, 'doctorSlots'])->name('doctors.slots');

Route::get('/pharmacies', [PharmacyPageController::class, 'index'])->name('pharmacies.index');
Route::get('/pharmacies/{pharmacy}', [PharmacyPageController::class, 'show'])->name('pharmacies.show');

Route::get('/contact', [PageController::class, 'contact'])->name('contact');
Route::post('/contact', [PageController::class, 'contactSubmit'])->name('contact.submit');

Route::get('/for-providers', [StaticPageController::class, 'forProviders'])->name('for-providers');
Route::post('/for-providers', [StaticPageController::class, 'forProvidersSubmit'])->name('for-providers.submit');

// Careers: open vacancies and online applications (HR → Recruitment).
Route::get('/careers', [\App\Http\Controllers\CareersController::class, 'index'])->name('careers.index');
Route::get('/careers/{slug}', [\App\Http\Controllers\CareersController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('careers.show');
Route::middleware('throttle:6,10')->post('/careers/{slug}/apply', [\App\Http\Controllers\CareersController::class, 'apply'])->where('slug', '[a-z0-9-]+')->name('careers.apply');

// CRM: proposal and contract links the customer opens (accept / decline / sign), the business enquiry form, and staff print views.
Route::get('/proposal/{token}', [\App\Http\Controllers\Crm\CrmPublicController::class, 'proposal'])->where('token', '[A-Za-z0-9]{40,64}')->middleware('throttle:60,1')->name('crm.proposal.show');
Route::post('/proposal/{token}', [\App\Http\Controllers\Crm\CrmPublicController::class, 'proposalDecide'])->where('token', '[A-Za-z0-9]{40,64}')->middleware('throttle:10,10')->name('crm.proposal.decide');
Route::get('/contract/{token}', [\App\Http\Controllers\Crm\CrmPublicController::class, 'contract'])->where('token', '[A-Za-z0-9]{40,64}')->middleware('throttle:60,1')->name('crm.contract.show');
Route::post('/contract/{token}', [\App\Http\Controllers\Crm\CrmPublicController::class, 'contractSign'])->where('token', '[A-Za-z0-9]{40,64}')->middleware('throttle:10,10')->name('crm.contract.sign');
Route::get('/business', [\App\Http\Controllers\Crm\CrmPublicController::class, 'business'])->name('business');
Route::post('/business', [\App\Http\Controllers\Crm\CrmPublicController::class, 'businessSubmit'])->middleware('throttle:5,10')->name('business.submit');
Route::get('/crm-print/{kind}/{id}', [\App\Http\Controllers\Crm\CrmPublicController::class, 'print'])->whereIn('kind', ['proposal', 'contract'])->whereNumber('id')->middleware(['auth', 'throttle:60,1'])->name('crm.print');

// CRM business portal: the invite link (set a password), the portal pages (/account/business) and credential files.
Route::get('/business-portal/{token}', [\App\Http\Controllers\Crm\BusinessPortalController::class, 'invite'])->where('token', '[A-Za-z0-9]{32,64}')->middleware('throttle:30,1')->name('business-portal.accept');
Route::post('/business-portal/{token}', [\App\Http\Controllers\Crm\BusinessPortalController::class, 'acceptInvite'])->where('token', '[A-Za-z0-9]{32,64}')->middleware('throttle:10,10')->name('business-portal.accept.store');
Route::get('/crm-file/credential/{credential}', [\App\Http\Controllers\Crm\BusinessPortalController::class, 'credentialFile'])->whereNumber('credential')->middleware(['auth', 'throttle:60,1'])->name('crm.credential.file');
Route::get('/crm-file/task-comment/{comment}', [\App\Http\Controllers\Crm\BusinessPortalController::class, 'taskFile'])->whereNumber('comment')->middleware(['auth', 'throttle:60,1'])->name('crm.task.file');
// Documents opened from the mobile app: 10-minute signed links issued by the API after an access check (checked again here).
Route::middleware(['signed', 'throttle:60,1'])->prefix('app-doc')->name('app-doc.')->controller(\App\Http\Controllers\AppDocController::class)->group(function () {
    Route::get('/payslip/{payslip}', 'payslip')->whereNumber('payslip')->name('payslip');
    Route::get('/team-file/{message}', 'teamFile')->whereNumber('message')->name('team-file');
    Route::get('/invoice/{invoice}', 'invoice')->whereNumber('invoice')->name('invoice');
    Route::get('/statement/{contact}', 'statement')->whereNumber('contact')->name('statement');
    Route::get('/my-data/{dsr}', 'dataExport')->whereNumber('dsr')->name('data-export');
});
Route::get('/team-file/{message}', function (\Illuminate\Http\Request $request, int $message) {
    return \App\Services\Team\TeamChat::fileResponse(\App\Models\Team\Message::query()->with('conversation')->findOrFail($message), $request->user());
})->whereNumber('message')->middleware(['auth', 'throttle:60,1'])->name('team.file');
Route::middleware(['auth', 'throttle:120,1'])->prefix('account/business')->name('account.business.')->controller(\App\Http\Controllers\Crm\BusinessPortalController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/proposals', 'proposals')->name('proposals');
    Route::get('/contracts', 'contracts')->name('contracts');
    Route::get('/invoices', 'invoices')->name('invoices');
    Route::get('/invoices/{invoice}', 'invoice')->whereNumber('invoice')->name('invoice');
    Route::get('/statement', 'statement')->name('statement');
    Route::get('/projects', 'projects')->name('projects');
    Route::get('/credentials', 'credentials')->name('credentials');
    Route::post('/credentials', 'uploadCredential')->middleware('throttle:20,10')->name('credentials.store');
    Route::get('/support', 'support')->name('support');
    Route::post('/support', 'openTicket')->middleware('throttle:support-write')->name('support.store');
    Route::get('/help', 'help')->name('help');
});

// Marketing: email open pixel, tracked links, unsubscribe (also one-click POST from mail apps) and sign-up forms.
Route::prefix('mkt')->name('mkt.')->controller(\App\Http\Controllers\Marketing\MarketingController::class)->middleware('throttle:240,1')->group(function () {
    Route::get('/o/{token}.gif', 'open')->where('token', '[A-Za-z0-9]{40}')->name('open');
    Route::get('/c/{token}', 'click')->where('token', '[A-Za-z0-9]{40}')->name('click');
    Route::get('/u/{token}', 'unsubscribeForm')->where('token', '[A-Za-z0-9]{40}')->name('unsubscribe');
    Route::post('/u/{token}', 'unsubscribe')->where('token', '[A-Za-z0-9]{40}')->name('unsubscribe.store');
});
Route::get('/join/{slug}', [\App\Http\Controllers\Marketing\MarketingController::class, 'showForm'])->where('slug', '[a-z0-9-]{1,60}')->middleware('throttle:60,1')->name('mkt.form.show');
Route::post('/join/{slug}', [\App\Http\Controllers\Marketing\MarketingController::class, 'submitForm'])->where('slug', '[a-z0-9-]{1,60}')->middleware('throttle:10,10')->name('mkt.form.store');
Route::get('/join/{slug}/thanks', [\App\Http\Controllers\Marketing\MarketingController::class, 'thanks'])->where('slug', '[a-z0-9-]{1,60}')->name('mkt.form.thanks');

// Sales agent portal: the invite link (set a password) and the portal pages (/account/agent).
Route::get('/agent-invite/{token}', [\App\Http\Controllers\Sales\AgentPortalController::class, 'invite'])->where('token', '[A-Za-z0-9]{32,64}')->middleware('throttle:30,1')->name('agent-invite.show');
Route::post('/agent-invite/{token}', [\App\Http\Controllers\Sales\AgentPortalController::class, 'acceptInvite'])->where('token', '[A-Za-z0-9]{32,64}')->middleware('throttle:10,10')->name('agent-invite.store');
Route::middleware(['auth', 'throttle:120,1'])->prefix('account/agent')->name('account.agent.')->controller(\App\Http\Controllers\Sales\AgentPortalController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/refer', 'refer')->name('refer');
    Route::post('/refer', 'storeReferral')->middleware('throttle:20,60')->name('refer.store');
    Route::get('/referrals', 'referrals')->name('referrals');
    Route::get('/commission', 'commission')->name('commission');
});

Route::get('/emergency', [StaticPageController::class, 'emergency'])->name('emergency');
Route::get('/emergency-results', [EmergencyResultsController::class, 'show'])->name('emergency.results');
Route::post('/emergency/submit', [\App\Http\Controllers\TriageSubmissionController::class, 'store'])->name('emergency.submit');
Route::post('/emergency/alert-contact', [EmergencyResultsController::class, 'alertContact'])->name('emergency.alert-contact');
// Patient request scenarios (Staff → Triage → Patient request scenarios): what each colour does.
Route::middleware('throttle:120,1')->get('/emergency/scenario/{level}.json', [\App\Http\Controllers\TriageScenarioController::class, 'show'])->where('level', 'red|orange|yellow|green|virtual')->name('emergency.scenario.json');
Route::get('/emergency/scenario/{level}', [\App\Http\Controllers\TriageScenarioController::class, 'page'])->where('level', 'red|orange|yellow|green|virtual')->name('emergency.scenario');
Route::get('/topic-of-the-month', [\App\Http\Controllers\HealthTopicController::class, 'current'])->name('topic.show');
Route::get('/topics/{topic}', [\App\Http\Controllers\HealthTopicController::class, 'show'])->name('topic.view');
Route::get('/testimonials/submit', [\App\Http\Controllers\HealthTopicController::class, 'createTestimonial'])->name('testimonials.create');
Route::post('/testimonials/submit', [\App\Http\Controllers\HealthTopicController::class, 'storeTestimonial'])->middleware('throttle:10,1')->name('testimonials.store');
// "Get connected to a Doctor in 30min" → the recovered doctor-now flow (login required).
Route::redirect('/see-a-doctor-now', '/account/see-a-doctor')->name('instant-consult');
Route::get('/assets/triage-config.json', [TriageConfigController::class, 'show'])->name('triage-config.json');

// About, How It Works, FAQ, Privacy, Terms and the POPIA notice are pure
// content — real page-builder pages (see SeedSitePages), editable from
// /staff/pages without a deploy. Named routes to the same renderer the
// catch-all uses below, so route('about') etc. still resolve from Blade.
// (/faq is routed in web_support.php — it forwards to the /help centre.)
foreach (['about', 'how-it-works', 'privacy', 'terms', 'legal-popia'] as $contentSlug) {
    Route::get("/{$contentSlug}", fn (
        \Illuminate\Http\Request $request,
        PageBuilderRenderController $controller,
        \App\PageBuilder\Rendering\PageRenderer $renderer,
        \App\PageBuilder\Templates\TemplateResolver $templates,
    ) => $controller->render($request, $contentSlug, $renderer, $templates))->name($contentSlug);
}

Route::get('/shuttle', [ShuttlePageController::class, 'index'])->name('shuttle');
Route::post('/shuttle/quote', [ShuttlePageController::class, 'quote'])->middleware('throttle:30,1')->name('shuttle.quote');
// Back button / refresh / "back()" after a POST quote lands here as a GET — show the form instead of a 405.
Route::get('/shuttle/quote', [ShuttlePageController::class, 'index']);

// Public read-only "follow my trip" link (tokenized, expires when the ride ends).
Route::get('/trip/{token}', [\App\Http\Controllers\ShareTripController::class, 'show'])->middleware('throttle:30,1')->name('trip.share');
Route::get('/trip/{token}/status', [\App\Http\Controllers\ShareTripController::class, 'status'])->middleware('throttle:40,1')->name('trip.status');

// Cron-free background jobs trigger for an external pinger (key in settings; 404 while unset).
Route::get('/tick', \App\Http\Controllers\TickController::class)->middleware('throttle:10,1')->name('tick');

Route::get('/shop', [ShopPageController::class, 'index'])->name('shop.index');
Route::get('/shop/{product}', [ShopPageController::class, 'show'])->name('shop.show');

Route::get('/health-articles', [\App\Http\Controllers\HealthArticlePageController::class, 'index'])->name('health-articles.index');
Route::get('/health-articles/{slug}', [\App\Http\Controllers\HealthArticlePageController::class, 'show'])->name('health-articles.show');

Route::get('/radiology', [ThirdPartyPageController::class, 'radiologyIndex'])->name('radiology.index');
Route::get('/laboratories', [ThirdPartyPageController::class, 'laboratoriesIndex'])->name('laboratories.index');
Route::get('/allied', [ThirdPartyPageController::class, 'alliedIndex'])->name('allied.index');
Route::get('/allied/{provider}', [ThirdPartyPageController::class, 'alliedShow'])->name('allied.show');
Route::redirect('/labs', '/laboratories', 301)->name('labs.index');
Route::get('/labs/{lab}', [ThirdPartyPageController::class, 'labsShow'])->name('labs.show');
// Old "Physio & specialists" detail URLs now live under /allied.
Route::get('/specialists/{specialist}', fn (\App\Models\ThirdPartyProfile $specialist) => redirect()->route('allied.show', $specialist, 301))->name('specialists.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [WebAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [WebAuthController::class, 'login'])->name('login.store');
    Route::get('/register', [WebAuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [WebAuthController::class, 'register'])->name('register.store');

    // Patient-only signup wizard — separate flow from the flat /register
    // above (which stays as-is for drivers and anyone linking straight to
    // it). See RegistrationWizardController for why.
    Route::prefix('join')->name('register.wizard.')->group(function () {
        Route::get('/', [RegistrationWizardController::class, 'showAccount'])->name('account');
        Route::post('/', [RegistrationWizardController::class, 'storeAccount'])->name('account.store');
        Route::get('/medical', [RegistrationWizardController::class, 'showMedical'])->name('medical');
        Route::post('/medical', [RegistrationWizardController::class, 'storeMedical'])->name('medical.store');
        Route::get('/scheme', [RegistrationWizardController::class, 'showScheme'])->name('scheme');
        Route::post('/scheme', [RegistrationWizardController::class, 'storeScheme'])->name('scheme.store');
        Route::get('/documents', [RegistrationWizardController::class, 'showDocuments'])->name('documents');
        Route::post('/documents', [RegistrationWizardController::class, 'storeDocuments'])->name('documents.store');
    });
});

Route::middleware('auth')->group(function () {
    require __DIR__.'/web_doctor_match.php';
    Route::post('/logout', [WebAuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/appointments', [WebAppointmentController::class, 'store'])->name('appointments.store');

    Route::prefix('account')->name('account.')->group(function () {
        Route::get('/appointments', [AccountAppointmentsController::class, 'index'])->name('appointments');
        Route::post('/appointments/{appointment}/cancel', [AccountAppointmentsController::class, 'cancel'])->name('appointments.cancel');
        Route::get('/prescriptions', [AccountPrescriptionsController::class, 'index'])->name('prescriptions');
        Route::get('/results', [AccountResultsController::class, 'index'])->name('results');
        Route::get('/record', [AccountRecordController::class, 'index'])->name('record');
        Route::get('/orders', [AccountOrdersController::class, 'index'])->name('orders');
        Route::get('/rides', [AccountRidesController::class, 'index'])->name('rides');
        Route::post('/saved-places', [\App\Http\Controllers\Account\SavedPlacesController::class, 'store'])->middleware('throttle:30,1')->name('saved-places.store');
        Route::delete('/saved-places/{id}', [\App\Http\Controllers\Account\SavedPlacesController::class, 'destroy'])->whereNumber('id')->middleware('throttle:30,1')->name('saved-places.destroy');
        Route::get('/invoices', [AccountInvoicesController::class, 'index'])->name('invoices');
        Route::get('/profile', [AccountProfileController::class, 'edit'])->name('profile');
        Route::post('/profile', [AccountProfileController::class, 'update'])->name('profile.update');
        Route::get('/settings', [AccountSettingsController::class, 'edit'])->name('settings');
        Route::post('/settings/password', [AccountSettingsController::class, 'updatePassword'])->name('settings.password');

        // Chat, notifications, video (policy/ownership-checked in the controllers).
        Route::get('/appointments/{appointment}/video', [AccountAppointmentsController::class, 'video'])->name('appointments.video');
        Route::get('/messages', [\App\Http\Controllers\Account\MessagesController::class, 'index'])->name('messages');
        Route::post('/messages/start', [\App\Http\Controllers\Account\MessagesController::class, 'start'])->name('messages.start');
        Route::get('/messages/{conversation}/poll', [\App\Http\Controllers\Account\MessagesController::class, 'poll'])->whereNumber('conversation')->name('messages.poll');
        Route::middleware('throttle:60,1')->post('/messages/{conversation}', [\App\Http\Controllers\Account\MessagesController::class, 'send'])->whereNumber('conversation')->name('messages.send');
        Route::get('/notifications', [\App\Http\Controllers\Account\NotificationsController::class, 'index'])->name('notifications');
        Route::get('/notifications/poll', [\App\Http\Controllers\Account\NotificationsController::class, 'poll'])->middleware('throttle:60,1')->name('notifications.poll');
        Route::post('/notifications/read-all', [\App\Http\Controllers\Account\NotificationsController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/notifications/clear', [\App\Http\Controllers\Account\NotificationsController::class, 'clear'])->name('notifications.clear');
        Route::get('/notifications/{id}/open', [\App\Http\Controllers\Account\NotificationsController::class, 'open'])->whereNumber('id')->name('notifications.open');
        Route::delete('/notifications/{id}', [\App\Http\Controllers\Account\NotificationsController::class, 'destroy'])->whereNumber('id')->name('notifications.destroy');
    });
    Route::post('/rides', [WebRideController::class, 'store'])->middleware('throttle:10,1')->name('rides.store');
    Route::post('/rides/{ride}/return', [WebRideController::class, 'requestReturn'])->name('rides.return');
    Route::get('/rides/{ride}/track', [RideTrackingController::class, 'show'])->name('rides.track');
    Route::get('/rides/{ride}/status', [RideTrackingController::class, 'status'])->middleware('throttle:120,1')->name('rides.status');
    Route::get('/rides/{ride}/cancel-preview', [WebRideController::class, 'cancelPreview'])->middleware('throttle:30,1')->name('rides.cancel-preview');
    Route::post('/rides/{ride}/cancel', [WebRideController::class, 'cancel'])->middleware('throttle:10,1')->name('rides.cancel');
    Route::post('/rides/{ride}/retry', [WebRideController::class, 'retry'])->middleware('throttle:10,1')->name('rides.retry');
    Route::post('/rides/{ride}/sos', [WebRideController::class, 'sos'])->middleware('throttle:5,1')->name('rides.sos');
    Route::post('/rides/{ride}/rate', [WebRideController::class, 'rate'])->middleware('throttle:10,1')->name('rides.rate');

    // Web driver console (drivers test/drive from a phone browser).
    Route::middleware('role:'.\App\Models\User::ROLE_DRIVER)->prefix('driver')->name('driver.')->group(function () {
        Route::get('/', [\App\Http\Controllers\DriverConsoleController::class, 'index'])->name('console');
        Route::get('/state', [\App\Http\Controllers\DriverConsoleController::class, 'state'])->middleware('throttle:120,1')->name('state');
        Route::post('/online', [\App\Http\Controllers\DriverConsoleController::class, 'online'])->middleware('throttle:20,1')->name('online');
        Route::post('/location', [\App\Http\Controllers\DriverConsoleController::class, 'location'])->middleware('throttle:60,1')->name('location');
        Route::post('/offers/{offer}/accept', [\App\Http\Controllers\DriverConsoleController::class, 'acceptOffer'])->middleware('throttle:30,1')->name('offers.accept');
        Route::post('/offers/{offer}/decline', [\App\Http\Controllers\DriverConsoleController::class, 'declineOffer'])->middleware('throttle:30,1')->name('offers.decline');
        Route::post('/rides/{ride}/claim', [\App\Http\Controllers\DriverConsoleController::class, 'claim'])->middleware('throttle:30,1')->name('rides.claim');
        Route::post('/rides/{ride}/status', [\App\Http\Controllers\DriverConsoleController::class, 'status'])->middleware('throttle:30,1')->name('rides.status');
        Route::post('/rides/{ride}/cancel', [\App\Http\Controllers\DriverConsoleController::class, 'cancel'])->middleware('throttle:10,1')->name('rides.cancel');
        Route::post('/rides/{ride}/no-show', [\App\Http\Controllers\DriverConsoleController::class, 'noShow'])->middleware('throttle:10,1')->name('rides.no-show');
        Route::post('/rides/{ride}/rate', [\App\Http\Controllers\DriverConsoleController::class, 'rate'])->middleware('throttle:10,1')->name('rides.rate');
    });
    Route::post('/pharmacies/{pharmacy}/checkout', [PharmacyPageController::class, 'checkout'])->name('pharmacies.checkout');
    Route::get('/staff/notifications/unread-count', function () {
        $user = request()->user();
        $latest = $user->unreadNotifications()->latest()->first();

        return response()->json([
            'count' => $user->unreadNotifications()->count(),
            'latest' => $latest ? ['title' => $latest->data['title'] ?? null, 'body' => isset($latest->data['body']) ? strip_tags((string) $latest->data['body']) : null] : null,
        ]);
    })->middleware('throttle:60,1')->name('staff.notifications.unread-count');
    Route::get('/staff/preview/pages/{page}', [PageBuilderPreviewController::class, 'show'])->name('page-builder.preview');
    require __DIR__.'/web_privacy.php';
    require __DIR__.'/web_health.php';
    require __DIR__.'/web_platform.php';
    require __DIR__.'/web_commerce.php';
    require __DIR__.'/web_dispatch.php';
});

// Support stream: /help, /faq, newsletter, /account/support, /account/feedback.
require __DIR__.'/web_support.php';
require __DIR__.'/web_video.php';
require __DIR__.'/web_consult_hub.php';
require __DIR__.'/web_payments.php';
require __DIR__.'/web_safety.php';
require __DIR__.'/web_finance.php';
require __DIR__.'/web_accounting.php';
require __DIR__.'/web_practice_billing.php';
require __DIR__.'/web_practice_calls.php';
require __DIR__.'/web_dashboards.php';

// Page builder catch-all — must stay last. Never matches a path starting
// with a reserved segment (auth, dashboard, checkout, rides, the Filament
// panels, or the API), regardless of route registration order, since that
// exclusion is baked into the route's own pattern rather than relying on
// "runs after everything else" alone.
Route::get('/{path}', [PageBuilderRenderController::class, 'render'])
    ->where('path', '^(?!(login|register|join|dashboard|account|logout|appointments|checkout|rides|staff|vendor|partner|api|contact|doctors|clinics|pharmacies|storage|build|about|how-it-works|for-providers|faq|privacy|terms|legal-popia|shop|labs|specialists|shuttle|emergency|assets|driver|trip|tick|health-articles|general-practitioners|dentists|virtual-consult|radiology|laboratories|allied|see-a-doctor-now|topic-of-the-month|topics|testimonials|pay|payments|careers|proposal|contract|business|business-portal|crm-print|crm-file|agent-invite|mkt)(/|$)).+$')
    ->name('page-builder.render');
