<?php

namespace App\Services\Sales;

use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Models\Accounting\Contact;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadSource;
use App\Models\PatientProfile;
use App\Models\Sales\Agent;
use App\Models\Sales\CommissionPlan;
use App\Models\User;
use App\Services\Crm\ActivityService;
use App\Services\Crm\Crm;
use App\Services\Crm\CrmMailer;
use App\Services\Crm\LeadService;
use App\Services\Privacy\ConsentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * External sales agents: their record and supplier account, the website portal invite (/agent-invite/{token}),
 * and referring a business (a CRM lead that stays theirs, so the deal it becomes earns them commission).
 */
class AgentService
{
    public const INVITE_DAYS = 14;

    public const SOURCE = 'Agent referral';

    private const STAFF_ROLES = [User::ROLE_SUPER_ADMIN, User::ROLE_EMPLOYEE];

    public function __construct(private ActivityService $activities) {}

    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Sales::ready() && Schema::hasTable('sales_agents');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }

    /** The active agent this website login belongs to, or null. */
    public static function forUser(?User $u): ?Agent
    {
        if (! $u || $u->status !== 'active' || in_array($u->role, self::STAFF_ROLES, true) || ! self::ready()) {
            return null;
        }

        return Agent::query()->where('user_id', $u->id)->where('status', 'active')->first();
    }

    public function save(Agent $a, array $d, ?User $by): Agent
    {
        $email = Str::lower(trim((string) ($d['email'] ?? '')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Enter a valid email address.']);
        }
        if (Agent::query()->whereKeyNot($a->id ?? 0)->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => 'Another agent already uses '.$email.'.']);
        }
        $staff = User::query()->whereRaw('LOWER(email) = ?', [$email])->whereIn('role', self::STAFF_ROLES)->exists();
        if ($staff) {
            throw ValidationException::withMessages(['email' => $email.' is a Prompt Aid staff login. Staff earn commission through a staff plan, not as agents.']);
        }
        if (trim((string) ($d['name'] ?? '')) === '') {
            throw ValidationException::withMessages(['name' => 'Enter the agent\'s name.']);
        }
        $planId = ! empty($d['plan_id']) ? (int) $d['plan_id'] : null;
        if ($planId && ! CommissionPlan::query()->whereKey($planId)->whereIn('applies_to', ['agents', 'both'])->exists()) {
            throw ValidationException::withMessages(['plan_id' => 'Choose a commission plan meant for agents.']);
        }
        $emailChanged = $a->exists && Str::lower((string) $a->email) !== $email;

        return DB::transaction(function () use ($a, $d, $by, $email, $planId, $emailChanged) {
            $isNew = ! $a->exists;
            // A field left out keeps its value (only the form's fields change).
            $text = fn (string $k, int $max) => array_key_exists($k, $d) ? (mb_substr(trim((string) $d[$k]), 0, $max) ?: null) : $a->{$k};
            $a->fill([
                'name' => mb_substr(trim((string) $d['name']), 0, 120), 'company' => $text('company', 160), 'email' => $email,
                'phone' => $text('phone', 30), 'id_or_reg_number' => $text('id_or_reg_number', 40),
                'vat_registered' => array_key_exists('vat_registered', $d) ? (bool) $d['vat_registered'] : (bool) $a->vat_registered, 'vat_number' => $text('vat_number', 30),
                'plan_id' => array_key_exists('plan_id', $d) ? $planId : $a->plan_id,
                'manager_id' => array_key_exists('manager_id', $d) ? ($d['manager_id'] ?: null) : $a->manager_id, 'notes' => array_key_exists('notes', $d) ? $d['notes'] : $a->notes,
                'status' => array_key_exists($d['status'] ?? '', Agent::STATUSES) ? $d['status'] : ($a->status ?? 'active'),
                'starts_on' => $d['starts_on'] ?? $a->starts_on?->toDateString() ?? now()->toDateString(),
            ]);
            if ($isNew) {
                $a->created_by = $by?->id;
            }
            if ($emailChanged && $a->user_id) {
                $a->user_id = null; // a new email means a new login: invite them again
                $a->portal_token = null;
            }
            if ($a->status !== 'active') {
                $a->portal_token = null;
                $a->portal_token_expires_at = null;
            }
            $a->save();
            $this->supplierFor($a);

            return $a->fresh();
        });
    }

    /** The agent's supplier account in Accounting (created on first use, kept in step with their details). */
    public function supplierFor(Agent $a): Contact
    {
        $c = $a->contact_id ? Contact::query()->find($a->contact_id) : null;
        $fields = ['name' => $a->company ?: $a->name, 'email' => $a->email, 'phone' => $a->phone, 'vat_number' => $a->vat_registered ? $a->vat_number : null];
        if (! $c) {
            $c = Contact::query()->create($fields + ['type' => 'supplier']);
            $a->forceFill(['contact_id' => $c->id])->saveQuietly();
        } else {
            $c->fill($fields);
            if ($c->type === 'customer') {
                $c->type = 'both';
            }
            $c->save();
        }

        return $c;
    }

    /** Website access: links an existing website login with the same email, or emails a link to set a password. */
    public function invite(Agent $a, ?User $by, ?string $message = null): array
    {
        if ($a->status !== 'active') {
            throw ValidationException::withMessages(['email' => $a->name.' is inactive. Make them active first.']);
        }
        $email = Str::lower($a->email);
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user && in_array($user->role, self::STAFF_ROLES, true)) {
            throw ValidationException::withMessages(['email' => $email.' is a Prompt Aid staff login.']);
        }
        if ($user && $user->status !== 'active') {
            throw ValidationException::withMessages(['email' => 'The website login for '.$email.' is not active.']);
        }
        if ($user) {
            $a->forceFill(['user_id' => $user->id, 'portal_token' => null, 'portal_token_expires_at' => null, 'portal_invited_at' => now()])->save();
            $url = route('account.agent.index');
            $intro = 'You now have access to the Prompt Aid agent portal: refer businesses, follow your referrals and see your commission. Log in with your usual Prompt Aid details.';
            $button = 'Open the agent portal';
        } else {
            $token = Str::random(48);
            $a->forceFill(['portal_token' => $token, 'portal_token_expires_at' => now()->addDays(self::INVITE_DAYS), 'portal_invited_at' => now()])->save();
            $url = route('agent-invite.show', $token);
            $intro = 'You have been invited to the Prompt Aid agent portal: refer businesses, follow your referrals and see your commission. Choose a password to get started (the link works for '.self::INVITE_DAYS.' days).';
            $button = 'Set up my login';
        }
        $emailed = false;
        if (CrmMailer::configured()) {
            app(CrmMailer::class)->sendLink($email, 'Your Prompt Aid agent portal', $intro, $button, $url, $message);
            $emailed = true;
        }

        return ['url' => $url, 'emailed' => $emailed, 'linked' => (bool) $user];
    }

    /** The agent an invite link belongs to, if the link is still good. */
    public static function invited(string $token): ?Agent
    {
        if (! self::ready() || strlen($token) < 32) {
            return null;
        }
        $a = Agent::query()->where('portal_token', $token)->where('status', 'active')->first();

        return $a && $a->portal_token_expires_at?->isFuture() ? $a : null;
    }

    /** @return array{user: User, created: bool} */
    public function accept(Agent $a, string $password, Request $request): array
    {
        $email = Str::lower($a->email);

        return DB::transaction(function () use ($a, $password, $email, $request) {
            $existing = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            if ($existing) {
                if (in_array($existing->role, self::STAFF_ROLES, true) || $existing->status !== 'active') {
                    throw ValidationException::withMessages(['password' => 'This invite can no longer be used. Ask your Prompt Aid contact for a new one.']);
                }
                $a->forceFill(['user_id' => $existing->id, 'portal_token' => null, 'portal_token_expires_at' => null])->save();

                return ['user' => $existing, 'created' => false];
            }
            $user = User::query()->create([
                'name' => $a->name, 'email' => $email, 'password' => Hash::make($password),
                'role' => User::ROLE_PATIENT, // a normal website login; the agent portal comes from the agent record
                'status' => 'active',
            ]);
            PatientProfile::query()->create(['user_id' => $user->id]);
            app(ConsentService::class)->recordRegistration($user, ConsentService::purposesFromRequest($request), 'web', $request);
            $a->forceFill(['user_id' => $user->id, 'portal_token' => null, 'portal_token_expires_at' => null])->save();

            return ['user' => $user, 'created' => true];
        });
    }

    /**
     * An agent refers a business: a new CRM lead marked as theirs. A business we already know (open lead or customer)
     * can't be claimed, so two agents never earn on the same customer.
     */
    public function refer(Agent $a, array $d): Lead
    {
        $leads = app(LeadService::class);
        if ($leads->duplicates($d)) {
            throw ValidationException::withMessages(['company' => 'This business is already in contact with Prompt Aid, so it can\'t be registered as your referral. Contact us if you think this is wrong.']);
        }
        $note = trim((string) ($d['notes'] ?? ''));

        return DB::transaction(function () use ($a, $d, $leads, $note) {
            $assignee = $a->manager_id && ($m = User::query()->find($a->manager_id)) && Sales::can('view', $m) ? $m->id : null;
            $lead = $leads->create([
                'name' => $d['name'], 'company' => $d['company'], 'title' => $d['title'] ?? null, 'email' => $d['email'] ?? null, 'phone' => $d['phone'] ?? null,
                'segment' => $d['segment'] ?? null, 'city' => $d['city'] ?? null, 'province' => $d['province'] ?? null, 'consent' => true,
                'source_id' => LeadSource::idFor(self::SOURCE), 'assigned_to' => $assignee,
                'description' => 'Referred by agent '.$a->label().($note !== '' ? "\n\n".$note : ''),
            ], null, 'agent', $a->id);
            $lead->forceFill(['agent_id' => $a->id])->save();
            Crm::notify($assignee ? User::query()->find($assignee) : Crm::staff(), 'Agent referral: '.$lead->label(), 'From '.$a->label(),
                LeadResource::getUrl('index', ['search' => $lead->reference], panel: 'admin'));

            return $lead;
        });
    }

    /** What the agent sees for a referral: plain-language progress. */
    public static function referralState(Lead $l): array
    {
        $deal = $l->contact_id ? \App\Models\Sales\Opportunity::query()->where('lead_id', $l->id)->where('agent_id', $l->agent_id)->latest('id')->first() : null;
        if ($deal) {
            return match ($deal->status) {
                'won' => ['Signed up', 'go'],
                'lost' => ['Did not go ahead', 'flat'],
                default => ['In discussion', 'wait'],
            };
        }
        if ($l->contact_id) {
            return ['Signed up', 'go'];
        }
        if ($l->is_lost || $l->is_junk) {
            return ['Not taken up', 'flat'];
        }

        return $l->last_contacted_at ? ['We are in touch', 'wait'] : ['Received', 'wait'];
    }
}
