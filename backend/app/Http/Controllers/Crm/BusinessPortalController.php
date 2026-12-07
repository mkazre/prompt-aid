<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Accounting\PrintController;
use App\Http\Controllers\Controller;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Accounting\Invoice;
use App\Models\Crm\Credential;
use App\Models\Crm\Person;
use App\Models\Crm\Project;
use App\Models\Faq;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Services\Crm\CredentialService;
use App\Services\Crm\Crm;
use App\Services\Crm\PortalService;
use App\Services\Support\SupportTicketService;
use App\Support\SupportSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * The business customer portal on the website (/account/business): a practice, pharmacy or other business customer
 * sees its proposals, contracts, invoices and statement, project progress, registrations (credentialing) and support.
 * Every query is pinned to a customer the signed-in user is linked to (crm_people.user_id with portal access).
 */
class BusinessPortalController extends Controller
{
    public const SESSION_KEY = 'business_portal_contact';

    /** Ticket categories that make sense for a business. */
    private const TICKET_CATEGORIES = ['payment' => 'Billing & invoices', 'technical' => 'Technical', 'booking' => 'Bookings & listings', 'other' => 'Something else'];

    /** @return array{0: Person, 1: Contact, 2: \Illuminate\Support\Collection} */
    private function ctx(Request $request): array
    {
        $people = PortalService::people($request->user());
        abort_if($people->isEmpty(), 403, 'You do not have access to a business portal. Ask your Prompt Aid contact to invite you.');
        $wanted = (int) ($request->query('c') ?: $request->session()->get(self::SESSION_KEY));
        $me = $people->firstWhere('contact_id', $wanted) ?? $people->first();
        if ($request->query('c') && (int) $request->query('c') !== $me->contact_id) {
            abort(404);
        }
        $request->session()->put(self::SESSION_KEY, $me->contact_id);
        if (! $me->portal_last_seen_at || $me->portal_last_seen_at->lt(now()->subMinutes(10))) {
            $me->forceFill(['portal_last_seen_at' => now()])->saveQuietly();
        }

        return [$me, $me->customer, $people];
    }

    private function page(string $view, string $active, Request $request, array $data = [])
    {
        [$me, $customer, $people] = $this->ctx($request);

        return response()->view('account.business.'.$view, $data + ['me' => $me, 'customer' => $customer, 'people' => $people, 'active' => $active])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function index(Request $request)
    {
        [$me, $c] = $this->ctx($request);

        return $this->page('index', 'overview', $request, [
            'stats' => PortalService::overview($c, $me),
            'proposals' => $c->proposals()->whereIn('status', ['sent', 'viewed'])->orderByDesc('date')->limit(5)->get(),
            'contracts' => $c->contracts()->where('status', 'sent')->orderByDesc('start_date')->limit(5)->get(),
            'owner' => $c->owner,
        ]);
    }

    public function proposals(Request $request)
    {
        [, $c] = $this->ctx($request);

        return $this->page('proposals', 'proposals', $request, [
            'proposals' => $c->proposals()->whereNotIn('status', ['draft', 'void'])->orderByDesc('date')->orderByDesc('id')->paginate(20),
        ]);
    }

    public function contracts(Request $request)
    {
        [, $c] = $this->ctx($request);

        return $this->page('contracts', 'contracts', $request, [
            'contracts' => $c->contracts()->with('type')->whereNotIn('status', ['draft', 'void'])->orderByDesc('start_date')->orderByDesc('id')->paginate(20),
        ]);
    }

    public function invoices(Request $request)
    {
        [$me, $c] = $this->ctx($request);
        abort_unless($me->seesFinance(), 403, 'Invoices are shown to your organisation\'s main contact and the people who receive invoices.');
        $invoices = $c->invoices()->whereNotIn('status', ['draft', 'void'])->orderByDesc('date')->orderByDesc('id')->paginate(25);

        return $this->page('invoices', 'invoices', $request, [
            'invoices' => $invoices,
            'open' => $c->invoices()->whereIn('status', ['approved', 'partial'])->get(),
            'payInfo' => AccountingSetting::current()->invoice_footer,
        ]);
    }

    public function invoice(Request $request, int $invoice)
    {
        [$me, $c] = $this->ctx($request);
        abort_unless($me->seesFinance(), 403);
        $inv = Invoice::query()->whereKey($invoice)->where('contact_id', $c->id)->whereNotIn('status', ['draft', 'void'])->firstOrFail();

        return app(PrintController::class)->documentView('invoice', $inv->id);
    }

    public function statement(Request $request)
    {
        [$me, $c] = $this->ctx($request);
        abort_unless($me->seesFinance(), 403);

        return app(PrintController::class)->statementView($request, $c->id);
    }

    public function projects(Request $request)
    {
        [, $c] = $this->ctx($request);
        $projects = $c->projects()->whereNot('status', 'cancelled')
            ->with(['milestones' => fn ($q) => $q->orderBy('sort')->orderBy('due_date')])
            ->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done')])
            ->orderByRaw("CASE WHEN status = 'completed' THEN 1 ELSE 0 END")->orderByDesc('id')->get();

        return $this->page('projects', 'projects', $request, ['projects' => $projects]);
    }

    public function credentials(Request $request)
    {
        [, $c] = $this->ctx($request);

        return $this->page('credentials', 'credentials', $request, [
            'compliance' => app(CredentialService::class)->compliance($c),
            'items' => $c->credentials()->current()->orderBy('type')->orderBy('holder')->get(),
            'types' => Credential::TYPES,
        ]);
    }

    public function uploadCredential(Request $request, CredentialService $svc)
    {
        [, $c] = $this->ctx($request);
        $d = $request->validate([
            'type' => ['required', Rule::in(array_keys(Credential::TYPES))],
            'holder' => ['nullable', 'string', 'max:120'],
            'number' => ['nullable', 'string', 'max:80'],
            'issuer' => ['nullable', 'string', 'max:120'],
            'issued_on' => ['nullable', 'date', 'before_or_equal:today'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'file' => ['required', 'file', 'mimes:'.CredentialService::FILE_MIMES, 'max:'.CredentialService::FILE_MAX_KB],
        ], ['file.required' => 'Attach the certificate or letter (PDF or photo).']);
        $svc->submit($c, $request->user(), $d, $request->file('file'));

        return redirect()->route('account.business.credentials')->with('success', 'Thank you. We will check the document and let you know.');
    }

    /** Staff with CRM access, or a portal user of the customer, may open a credential file. */
    public function credentialFile(Request $request, int $credential)
    {
        $cr = Credential::query()->findOrFail($credential);
        $user = $request->user();
        abort_unless(Crm::can('view') || PortalService::person($user, $cr->contact_id), 403);
        abort_unless($cr->file_path && Storage::disk(Credential::FILE_DISK)->exists($cr->file_path), 404);

        return Storage::disk(Credential::FILE_DISK)->response($cr->file_path, $cr->original_name ?: basename($cr->file_path), [
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** A file attached to a task discussion: only people on that task (or its department) may open it. */
    public function taskFile(Request $request, int $comment)
    {
        $c = \App\Models\Crm\TaskComment::query()->with('task')->findOrFail($comment);
        abort_unless($c->task && \App\Services\Crm\TaskService::canDiscuss($c->task, $request->user()), 403);

        return \App\Services\Crm\TaskService::fileResponse($c);
    }

    public function support(Request $request)
    {
        [, $c] = $this->ctx($request);

        return $this->page('support', 'support', $request, [
            'tickets' => SupportTicket::query()->with('user')->where('contact_id', $c->id)
                ->orderByRaw("CASE WHEN status = 'awaiting_reply' THEN 0 WHEN status = 'open' THEN 1 ELSE 2 END")->orderByDesc('last_reply_at')->paginate(20),
            'categories' => self::TICKET_CATEGORIES,
            'ticketsOn' => SupportSettings::bool('support_tickets_enabled'),
        ]);
    }

    public function openTicket(Request $request, SupportTicketService $svc)
    {
        [, $c] = $this->ctx($request);
        abort_unless(SupportSettings::bool('support_tickets_enabled'), 404);
        $d = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(self::TICKET_CATEGORIES))],
            'message' => ['required', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:'.SupportTicketReply::ATTACHMENT_MIMES, 'max:'.SupportTicketReply::ATTACHMENT_MAX_KB],
        ]);
        $ticket = $svc->open($request->user(), $d + ['contact_id' => $c->id], $request->file('attachment'));

        return redirect()->route('account.support.show', $ticket)->with('success', "Ticket {$ticket->reference} opened for {$c->name}. We'll reply here and notify you.");
    }

    public function help(Request $request)
    {
        $term = trim((string) $request->query('q'));

        return $this->page('help', 'help', $request, ['faqs' => Faq::forViewer('business', $term ?: null)->groupBy(fn ($f) => $f->category?->name ?? 'General'), 'q' => $term]);
    }

    // ---- Invite link (no login yet) -------------------------------------------------------

    public function invite(Request $request, string $token)
    {
        $p = PortalService::invited($token);
        if (! $p) {
            return response()->view('account.business.invite', ['p' => null], 404)->header('X-Robots-Tag', 'noindex, nofollow');
        }
        if (Auth::check() && $p->user_id === null && strtolower((string) Auth::user()->email) === strtolower((string) $p->email)) {
            // Already signed in with the invited email: link it straight away.
            try {
                app(PortalService::class)->accept($p, '', $request);
            } catch (\Illuminate\Validation\ValidationException) {
                return response()->view('account.business.invite', ['p' => null], 404);
            }

            return redirect()->route('account.business.index', ['c' => $p->contact_id]);
        }

        return response()->view('account.business.invite', ['p' => $p, 'existing' => \App\Models\User::query()->whereRaw('LOWER(email) = ?', [strtolower((string) $p->email)])->exists()])
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function acceptInvite(Request $request, string $token, PortalService $svc)
    {
        $p = PortalService::invited($token);
        abort_unless($p, 404);
        $existing = \App\Models\User::query()->whereRaw('LOWER(email) = ?', [strtolower((string) $p->email)])->exists();
        if ($existing) {
            // The link proves they own the mailbox: link the login they already have, then they sign in as usual.
            $svc->accept($p, '', $request);

            $request->session()->put('url.intended', route('account.business.index', ['c' => $p->contact_id]));

            return redirect()->route('login')->with('status', 'Your business portal is ready. Log in with your usual Prompt Aid details.');
        }
        $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
            'accept_terms' => ['accepted'],
        ], ['accept_terms.accepted' => 'Please accept the terms of use and privacy policy to continue.']);
        $r = $svc->accept($p, (string) $request->input('password'), $request);
        Auth::login($r['user']);
        $request->session()->regenerate();

        return redirect()->route('account.business.index', ['c' => $p->contact_id])->with('success', 'Welcome! Your login is ready.');
    }
}
