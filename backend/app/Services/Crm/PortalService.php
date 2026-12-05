<?php

namespace App\Services\Crm;

use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Crm\Person;
use App\Models\PatientProfile;
use App\Models\User;
use App\Services\Privacy\ConsentService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The business customer portal (website /account/business): who may use it, inviting
 * people at a customer, and creating their website login from the invite link.
 */
class PortalService
{
    public const INVITE_DAYS = 14;

    /** Staff logins never double as a customer's portal login. */
    private const STAFF_ROLES = [User::ROLE_SUPER_ADMIN, User::ROLE_EMPLOYEE];

    public function __construct(private ActivityService $activities) {}

    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Crm::ready() && Schema::hasTable('crm_credentials');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }

    public static function enabled(): bool
    {
        return self::ready() && (bool) AccountingSetting::current()->portal_enabled;
    }

    /** The user's portal memberships (one per customer), active people at active customers only. */
    public static function people(?User $u): Collection
    {
        if (! $u || $u->status !== 'active' || ! self::enabled()) {
            return collect();
        }

        return Person::query()->with('customer')
            ->where('user_id', $u->id)->where('portal_enabled', true)->where('is_active', true)
            ->whereHas('customer', fn ($q) => $q->whereIn('type', ['customer', 'both'])->where('is_active', true))
            ->orderBy('contact_id')->get();
    }

    public static function hasAccess(?User $u): bool
    {
        return self::people($u)->isNotEmpty();
    }

    /** The user's membership at one customer, or null. */
    public static function person(?User $u, ?int $contactId): ?Person
    {
        return $contactId ? self::people($u)->firstWhere('contact_id', $contactId) : null;
    }

    /**
     * Gives a person at a customer access to the portal. An existing website login with the same email
     * is linked straight away; otherwise they get a link to set a password (valid INVITE_DAYS days).
     *
     * @return array{url: string, emailed: bool, linked: bool}
     */
    public function invite(Person $p, ?User $by, ?string $message = null): array
    {
        $p->refresh()->load('customer');
        $email = Str::lower(trim((string) $p->email));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Add a valid email address for '.$p->name.' first.']);
        }
        if (! $p->is_active) {
            throw ValidationException::withMessages(['email' => $p->name.' is marked as no longer there.']);
        }
        if (! $p->customer || ! in_array($p->customer->type, ['customer', 'both'], true)) {
            throw ValidationException::withMessages(['email' => 'Only people at a customer can use the business portal.']);
        }
        $clash = Person::query()->where('contact_id', $p->contact_id)->whereKeyNot($p->id)->where('portal_enabled', true)
            ->whereRaw('LOWER(email) = ?', [$email])->exists();
        if ($clash) {
            throw ValidationException::withMessages(['email' => 'Someone else at this customer already uses '.$email.' for the portal.']);
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user && in_array($user->role, self::STAFF_ROLES, true)) {
            throw ValidationException::withMessages(['email' => $email.' is a Prompt Aid staff login: use the customer\'s own email address.']);
        }
        if ($user && $user->status !== 'active') {
            throw ValidationException::withMessages(['email' => 'The website login for '.$email.' is not active.']);
        }

        $company = $p->customer->name;
        if ($user) {
            $p->forceFill(['user_id' => $user->id, 'portal_enabled' => true, 'portal_token' => null, 'portal_token_expires_at' => null, 'portal_invited_at' => now()])->save();
            $url = route('account.business.index', ['c' => $p->contact_id]);
            $intro = 'You now have access to '.$company.'\'s business portal at Prompt Aid: proposals, contracts, invoices, projects, registrations and support in one place. Log in with your usual Prompt Aid details.';
            $button = 'Open the business portal';
        } else {
            $token = Str::random(48);
            $p->forceFill(['portal_enabled' => true, 'portal_token' => $token, 'portal_token_expires_at' => now()->addDays(self::INVITE_DAYS), 'portal_invited_at' => now()])->save();
            $url = route('business-portal.accept', $token);
            $intro = 'You have been invited to '.$company.'\'s business portal at Prompt Aid: proposals, contracts, invoices, projects, registrations and support in one place. Choose a password to get started (the link works for '.self::INVITE_DAYS.' days).';
            $button = 'Set up my login';
        }

        $emailed = false;
        if (CrmMailer::configured()) {
            app(CrmMailer::class)->sendLink($email, 'Your '.$company.' business portal', $intro, $button, $url, $message);
            $emailed = true;
        }
        $this->activities->log('customer', $p->contact_id, 'system', 'Business portal access given to '.$p->name.($user ? ' (existing login)' : ' (invited)'), null, $by);

        return ['url' => $url, 'emailed' => $emailed, 'linked' => (bool) $user];
    }

    public function revoke(Person $p, ?User $by): void
    {
        $p->forceFill(['portal_enabled' => false, 'portal_token' => null, 'portal_token_expires_at' => null])->save();
        $this->activities->log('customer', $p->contact_id, 'system', 'Business portal access removed for '.$p->name, null, $by);
    }

    /** The person an invite link belongs to, if the link is still good. */
    public static function invited(string $token): ?Person
    {
        if (! self::enabled() || strlen($token) < 32) {
            return null;
        }
        $p = Person::query()->with('customer')->where('portal_token', $token)->where('portal_enabled', true)->where('is_active', true)->first();

        return $p && $p->portal_token_expires_at && $p->portal_token_expires_at->isFuture() ? $p : null;
    }

    /**
     * Creates the website login from an invite link and signs nobody in (the controller does).
     * When a login with the email appeared in the meantime, the link (proof of the mailbox) links it instead.
     *
     * @return array{user: User, created: bool}
     */
    public function accept(Person $p, string $password, Request $request): array
    {
        $email = Str::lower(trim((string) $p->email));

        return DB::transaction(function () use ($p, $password, $email, $request) {
            $existing = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            if ($existing) {
                if (in_array($existing->role, self::STAFF_ROLES, true) || $existing->status !== 'active') {
                    throw ValidationException::withMessages(['password' => 'This invite can no longer be used. Ask your Prompt Aid contact for a new one.']);
                }
                $p->forceFill(['user_id' => $existing->id, 'portal_token' => null, 'portal_token_expires_at' => null])->save();

                return ['user' => $existing, 'created' => false];
            }

            $user = User::query()->create([
                'name' => $p->name ?: $email,
                'email' => $email,
                'password' => Hash::make($password),
                'role' => User::ROLE_PATIENT, // a normal website login; the business portal comes from the link to the customer
                'status' => 'active',
            ]);
            PatientProfile::query()->create(['user_id' => $user->id]);
            app(ConsentService::class)->recordRegistration($user, ConsentService::purposesFromRequest($request), 'web', $request);
            $p->forceFill(['user_id' => $user->id, 'portal_token' => null, 'portal_token_expires_at' => null])->save();
            $this->activities->log('customer', $p->contact_id, 'system', $p->name.' set up their business portal login', null, null);

            return ['user' => $user, 'created' => true];
        });
    }

    /** Portal summary numbers for one customer (the overview page). */
    public static function overview(Contact $c, Person $me): array
    {
        $finance = $me->seesFinance();
        $invoices = $finance ? $c->invoices()->whereIn('status', ['approved', 'partial'])->get() : collect();
        $creds = app(CredentialService::class)->compliance($c);

        return [
            'proposals_waiting' => $c->proposals()->whereIn('status', ['sent', 'viewed'])->count(),
            'contracts_waiting' => $c->contracts()->where('status', 'sent')->count(),
            'contracts_active' => ContractService::activeFor($c),
            'balance' => $finance ? round($invoices->sum(fn ($i) => $i->balanceDue()), 2) : null,
            'overdue' => $finance ? $invoices->filter(fn ($i) => $i->isOverdue())->count() : null,
            'projects_open' => $c->projects()->whereIn('status', \App\Models\Crm\Project::OPEN)->count(),
            'tickets_open' => $c->supportTickets()->whereIn('status', ['open', 'awaiting_reply'])->count(),
            'tickets_waiting' => $c->supportTickets()->where('status', 'awaiting_reply')->count(),
            'credentials' => $creds,
        ];
    }
}
