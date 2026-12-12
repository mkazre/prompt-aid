<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Accounting\Contact;
use App\Models\Accounting\Invoice;
use App\Models\Crm\Contract;
use App\Models\Crm\Credential;
use App\Models\Crm\Person;
use App\Models\Crm\Project;
use App\Models\Crm\Proposal;
use App\Services\Crm\CredentialService;
use App\Services\Crm\PortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/**
 * The business customer portal in the app (same as /account/business): proposals, contracts, invoices and statement,
 * projects and registrations. Every query is pinned to a customer the signed-in user is a portal contact of
 * (?c= picks one when they look after more than one business).
 */
class BusinessPortalController extends Controller
{
    /** @return array{0: Person, 1: Contact, 2: \Illuminate\Support\Collection} */
    private function ctx(Request $request): array
    {
        $people = PortalService::people($request->user());
        abort_if($people->isEmpty(), 403, 'You do not have access to a business portal. Ask your Prompt Aid contact to invite you.');
        $wanted = (int) $request->input('c', $request->query('c', 0));
        $me = $wanted ? $people->firstWhere('contact_id', $wanted) : $people->first();
        abort_unless($me, 404);
        if (! $me->portal_last_seen_at || $me->portal_last_seen_at->lt(now()->subMinutes(10))) {
            $me->forceFill(['portal_last_seen_at' => now()])->saveQuietly();
        }

        return [$me, $me->customer, $people];
    }

    private static function d($v): ?string
    {
        return $v?->toDateString();
    }

    /** GET /api/business?c= */
    public function index(Request $request): JsonResponse
    {
        [$me, $c, $people] = $this->ctx($request);
        $stats = PortalService::overview($c, $me);
        $stats['credentials'] = collect($stats['credentials'])->except('items')->all();

        return response()->json([
            'customer' => ['id' => $c->id, 'name' => $c->name],
            'businesses' => $people->map(fn (Person $p) => ['id' => $p->contact_id, 'name' => $p->customer?->name])->values(),
            'sees_finance' => $me->seesFinance(),
            'owner' => $c->owner ? ['name' => $c->owner->name, 'email' => $c->owner->email, 'phone' => $c->owner->phone] : null,
            'stats' => $stats,
        ]);
    }

    /** GET /api/business/documents?c= — proposals and contracts (opened through their secure public links). */
    public function documents(Request $request): JsonResponse
    {
        [, $c] = $this->ctx($request);

        return response()->json([
            'proposals' => $c->proposals()->whereNotIn('status', ['draft', 'void'])->orderByDesc('date')->orderByDesc('id')->limit(50)->get()
                ->map(fn (Proposal $p) => ['id' => $p->id, 'number' => $p->number, 'subject' => $p->subject, 'date' => self::d($p->date),
                    'valid_until' => self::d($p->valid_until), 'total' => (float) $p->total, 'status' => $p->status,
                    'status_label' => Proposal::STATUSES[$p->status] ?? $p->status, 'waiting' => in_array($p->status, Proposal::OPEN, true), 'url' => $p->publicUrl()])->values(),
            'contracts' => $c->contracts()->whereNotIn('status', ['draft', 'void'])->orderByDesc('start_date')->orderByDesc('id')->limit(50)->get()
                ->map(fn (Contract $k) => ['id' => $k->id, 'number' => $k->number, 'subject' => $k->subject, 'value' => $k->value !== null ? (float) $k->value : null,
                    'start' => self::d($k->start_date), 'end' => self::d($k->end_date), 'state' => $k->state(),
                    'state_label' => Contract::STATES[$k->state()] ?? $k->state(), 'waiting' => $k->status === 'sent', 'url' => $k->publicUrl()])->values(),
        ]);
    }

    /** GET /api/business/invoices?c= */
    public function invoices(Request $request): JsonResponse
    {
        [$me, $c] = $this->ctx($request);
        abort_unless($me->seesFinance(), 403, 'Invoices are shown to your organisation\'s main contact and the people who receive invoices.');
        $rows = $c->invoices()->whereNotIn('status', ['draft', 'void'])->orderByDesc('date')->orderByDesc('id')->limit(100)->get();

        return response()->json([
            'balance' => round($rows->whereIn('status', ['approved', 'partial'])->sum(fn (Invoice $i) => $i->balanceDue()), 2),
            'pay_info' => \App\Models\Accounting\AccountingSetting::current()->invoice_footer,
            'data' => $rows->map(fn (Invoice $i) => ['id' => $i->id, 'number' => $i->number, 'date' => self::d($i->date), 'due_date' => self::d($i->due_date),
                'total' => (float) $i->total, 'balance' => round($i->balanceDue(), 2), 'status' => $i->status, 'overdue' => $i->isOverdue()])->values(),
        ]);
    }

    /** GET /api/business/invoices/{id}/link?c= and /api/business/statement-link?c= — 10-minute signed links. */
    public function invoiceLink(Request $request, int $id): JsonResponse
    {
        [$me, $c] = $this->ctx($request);
        abort_unless($me->seesFinance(), 403);
        $inv = Invoice::query()->whereKey($id)->where('contact_id', $c->id)->whereNotIn('status', ['draft', 'void'])->firstOrFail();

        return response()->json(['url' => URL::temporarySignedRoute('app-doc.invoice', now()->addMinutes(10), ['invoice' => $inv->id, 'u' => $request->user()->id])]);
    }

    public function statementLink(Request $request): JsonResponse
    {
        [$me, $c] = $this->ctx($request);
        abort_unless($me->seesFinance(), 403);

        return response()->json(['url' => URL::temporarySignedRoute('app-doc.statement', now()->addMinutes(10), ['contact' => $c->id, 'u' => $request->user()->id])]);
    }

    /** GET /api/business/projects?c= */
    public function projects(Request $request): JsonResponse
    {
        [, $c] = $this->ctx($request);
        $rows = $c->projects()->whereNot('status', 'cancelled')->with(['milestones' => fn ($q) => $q->orderBy('sort')->orderBy('due_date')])
            ->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done')])
            ->orderByRaw("CASE WHEN status = 'completed' THEN 1 ELSE 0 END")->orderByDesc('id')->get();

        return response()->json(['data' => $rows->map(fn (Project $p) => [
            'id' => $p->id, 'number' => $p->number, 'name' => $p->name, 'status' => Project::STATUSES[$p->status] ?? $p->status,
            'start' => self::d($p->start_date), 'due' => self::d($p->due_date),
            'progress' => $p->tasks_count ? (int) round(100 * $p->done_count / $p->tasks_count) : ($p->status === 'completed' ? 100 : 0),
            'milestones' => $p->milestones->map(fn ($m) => ['name' => $m->name, 'due' => self::d($m->due_date), 'done' => (bool) $m->completed_at])->values(),
        ])->values()]);
    }

    /** GET /api/business/credentials?c= */
    public function credentials(Request $request, CredentialService $svc): JsonResponse
    {
        [, $c] = $this->ctx($request);
        $comp = $svc->compliance($c);

        return response()->json([
            'score' => $comp['score'], 'required' => $comp['required'], 'ok' => $comp['ok'],
            'needed' => collect($comp['items'])->map(fn ($i, $type) => ['type' => $type, 'label' => $i['label'], 'state' => $i['state'],
                'state_label' => Credential::STATES[$i['state']] ?? ucfirst($i['state'])])->values(),
            'items' => $c->credentials()->current()->orderBy('type')->orderBy('holder')->get()->map(fn (Credential $x) => [
                'id' => $x->id, 'type' => Credential::TYPES[$x->type] ?? $x->type, 'holder' => $x->holder, 'number' => $x->number,
                'expires_on' => self::d($x->expires_on), 'state' => $x->state(), 'state_label' => $x->stateLabel(), 'note' => $x->review_note])->values(),
            'types' => Credential::TYPES,
        ]);
    }

    /** POST /api/business/credentials (multipart) */
    public function uploadCredential(Request $request, CredentialService $svc): JsonResponse
    {
        [, $c] = $this->ctx($request);
        $d = $request->validate([
            'type' => ['required', Rule::in(array_keys(Credential::TYPES))], 'holder' => ['nullable', 'string', 'max:120'],
            'number' => ['nullable', 'string', 'max:80'], 'issuer' => ['nullable', 'string', 'max:120'],
            'issued_on' => ['nullable', 'date', 'before_or_equal:today'], 'expires_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'file' => ['required', 'file', 'mimes:'.CredentialService::FILE_MIMES, 'max:'.CredentialService::FILE_MAX_KB],
        ], ['file.required' => 'Attach the certificate or letter (PDF or photo).']);
        $svc->submit($c, $request->user(), $d, $request->file('file'));

        return response()->json(['message' => 'Thank you. We will check the document and let you know.'], 201);
    }
}
