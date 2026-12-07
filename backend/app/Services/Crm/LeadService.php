<?php

namespace App\Services\Crm;

use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Models\Accounting\Contact;
use App\Models\ContactMessage;
use App\Models\Crm\Department;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadSource;
use App\Models\Crm\LeadStatus;
use App\Models\Crm\Person;
use App\Models\ProviderApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Leads: capture (staff, website forms, provider applications), work them on the board, then win (→ customer) or lose them. */
class LeadService
{
    public const FIELDS = ['name', 'company', 'title', 'email', 'phone', 'website', 'segment', 'city', 'province', 'description', 'value', 'status_id', 'source_id', 'assigned_to', 'campaign_id', 'department_id'];

    public function __construct(private ActivityService $activities) {}

    public function create(array $d, ?User $by, ?string $originType = null, ?int $originId = null): Lead
    {
        $d = $this->clean($d);
        if (empty($d['name'])) {
            throw ValidationException::withMessages(['name' => 'Enter the name of the person to speak to.']);
        }
        if (empty($d['email']) && empty($d['phone'])) {
            throw ValidationException::withMessages(['email' => 'Enter an email address or a phone number.']);
        }
        if (empty($d['department_id']) && DepartmentService::ready()) {
            // Leads land in the department that looks after their type of business.
            $d['department_id'] = Department::forSegment($d['segment'] ?? null);
        }
        $lead = Lead::query()->create(array_intersect_key($d, array_flip(self::FIELDS)) + [
            'created_by' => $by?->id, 'origin_type' => $originType, 'origin_id' => $originId,
            'consent_at' => ! empty($d['consent']) ? now() : null,
            'position' => (int) Lead::query()->max('position') + 1,
        ]);
        $this->activities->log('lead', $lead->id, 'system', 'Lead created'.($lead->source ? ' · '.$lead->source->name : ''), null, $by);
        $this->marketing($lead, $by);
        if ($lead->assigned_to && $lead->assigned_to !== $by?->id) {
            Crm::notify($lead->assignee, 'New lead for you: '.$lead->label(), $lead->segment ? (Crm::SEGMENTS[$lead->segment] ?? '') : 'Assigned by '.($by?->name ?? 'the system'),
                LeadResource::getUrl('index', ['search' => $lead->reference], panel: 'admin'));
        }

        return $lead;
    }

    /**
     * Marketing: a lead made on the website by a visitor who came from a campaign (tracked link or ?utm_campaign=) counts
     * for that campaign; then it joins any automatic email sequence it matches. Never blocks creating the lead.
     */
    private function marketing(Lead $lead, ?User $by): void
    {
        try {
            if (! \App\Services\Marketing\Marketing::ready()) {
                return;
            }
            if (! $by && ! $lead->campaign_id && ($cid = \App\Services\Marketing\Attribution::current())) {
                $lead->forceFill(['campaign_id' => $cid])->saveQuietly();
            }
            if ($lead->origin_type !== 'form') { // sign-up forms choose their own sequence (FormService)
                app(\App\Services\Marketing\SequenceService::class)->onLeadCreated($lead);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Same email / phone / company as an open lead or a customer: show it so staff don't capture it twice. */
    public function duplicates(array $d, ?int $exceptId = null): array
    {
        $email = Str::lower(trim((string) ($d['email'] ?? '')));
        $phone = preg_replace('/\D/', '', (string) ($d['phone'] ?? ''));
        $company = trim((string) ($d['company'] ?? ''));
        $out = [];
        $leads = Lead::query()->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->where(function ($q) use ($email, $phone, $company) {
                $q->whereRaw('1 = 0');
                if ($email !== '') {
                    $q->orWhereRaw('LOWER(email) = ?', [$email]);
                }
                if (strlen($phone) >= 9) {
                    $q->orWhere('phone', 'like', '%'.substr($phone, -9));
                }
                if ($company !== '') {
                    $q->orWhereRaw('LOWER(company) = ?', [Str::lower($company)]);
                }
            })->limit(5)->get();
        foreach ($leads as $l) {
            $out[] = 'Lead '.$l->reference.' · '.$l->label().' ('.$l->stateLabel().')';
        }
        $customers = Contact::query()->whereIn('type', ['customer', 'both'])
            ->where(function ($q) use ($email, $company) {
                $q->whereRaw('1 = 0');
                if ($email !== '') {
                    $q->orWhereRaw('LOWER(email) = ?', [$email]);
                }
                if ($company !== '') {
                    $q->orWhereRaw('LOWER(name) = ?', [Str::lower($company)]);
                }
            })->limit(5)->get();
        foreach ($customers as $c) {
            $out[] = 'Customer · '.$c->name;
        }

        return $out;
    }

    public function update(Lead $lead, array $d, ?User $by): Lead
    {
        $d = array_intersect_key($this->clean($d), array_flip(self::FIELDS));
        $before = $lead->assigned_to;
        if (DepartmentService::ready() && array_key_exists('segment', $d) && ! array_key_exists('department_id', $d) && $d['segment'] !== $lead->segment
            && (! $lead->department_id || $lead->department_id === Department::forSegment($lead->segment))) {
            // The type of business changed and the lead was in that type's department: move it along.
            $d['department_id'] = Department::forSegment($d['segment']) ?? $lead->department_id;
        }
        $lead->update($d);
        if ($lead->assigned_to && $lead->assigned_to !== $before && $lead->assigned_to !== $by?->id) {
            Crm::notify($lead->fresh()->assignee, 'Lead assigned to you: '.$lead->label(), 'By '.($by?->name ?? 'the system'), LeadResource::getUrl('index', ['search' => $lead->reference], panel: 'admin'));
        }

        return $lead;
    }

    /** Drag on the board: change the stage (and the order within it). */
    public function move(Lead $lead, int $statusId, ?int $beforeLeadId, ?User $by): Lead
    {
        if (! $lead->isOpen()) {
            throw ValidationException::withMessages(['lead' => 'Only open leads can be moved.']);
        }
        $status = LeadStatus::query()->where('is_active', true)->findOrFail($statusId);
        DB::transaction(function () use ($lead, $status, $beforeLeadId, $by) {
            $changed = $lead->status_id !== $status->id;
            $ids = Lead::query()->open()->where('status_id', $status->id)->whereKeyNot($lead->id)->orderBy('position')->orderBy('id')->pluck('id')->all();
            $at = $beforeLeadId ? array_search($beforeLeadId, $ids, true) : false;
            array_splice($ids, $at === false ? count($ids) : $at, 0, [$lead->id]);
            foreach ($ids as $i => $id) {
                Lead::query()->whereKey($id)->update(['position' => $i + 1]);
            }
            if ($changed) {
                $old = $lead->status?->name;
                $lead->update(['status_id' => $status->id]);
                $this->activities->log('lead', $lead->id, 'system', 'Moved from '.($old ?? '—').' to '.$status->name, null, $by);
            }
        });

        return $lead->fresh();
    }

    public function markLost(Lead $lead, string $reason, ?User $by, bool $junk = false): Lead
    {
        if ($lead->contact_id) {
            throw ValidationException::withMessages(['reason' => 'This lead has already been won.']);
        }
        if (! $junk && trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Say why it was lost (it helps the reports).']);
        }
        $lead->update(['is_lost' => ! $junk, 'is_junk' => $junk, 'lost_reason' => trim($reason) ?: null]);
        $this->activities->log('lead', $lead->id, 'system', $junk ? 'Marked as junk' : 'Marked as lost: '.$reason, null, $by);

        return $lead;
    }

    public function reopen(Lead $lead, ?User $by): Lead
    {
        if ($lead->contact_id) {
            throw ValidationException::withMessages(['lead' => 'This lead has already been won.']);
        }
        $lead->update(['is_lost' => false, 'is_junk' => false, 'lost_reason' => null]);
        $this->activities->log('lead', $lead->id, 'system', 'Reopened', null, $by);

        return $lead;
    }

    /**
     * Won: the lead becomes a customer (a new accounting contact, or an existing one), its person becomes the primary contact person,
     * and its activities, reminders and proposals move with it.
     */
    public function convert(Lead $lead, array $d, ?User $by): Contact
    {
        if ($lead->contact_id) {
            throw ValidationException::withMessages(['lead' => 'This lead has already been converted.']);
        }

        return DB::transaction(function () use ($lead, $d, $by) {
            if (! empty($d['existing_contact_id'])) {
                $c = Contact::query()->findOrFail($d['existing_contact_id']);
                if ($c->type === 'supplier') {
                    $c->update(['type' => 'both']);
                }
            } else {
                $name = trim((string) ($d['company'] ?? $lead->company ?? '')) ?: $lead->name;
                $c = Contact::query()->create(['type' => 'customer', 'name' => $name, 'email' => $d['email'] ?? $lead->email, 'phone' => $lead->phone,
                    'vat_number' => $d['vat_number'] ?? null, 'registration_number' => $d['registration_number'] ?? null, 'address' => $d['address'] ?? null]);
            }
            $c->update(array_filter(['segment' => $c->segment ?: $lead->segment, 'owner_id' => $c->owner_id ?: ($lead->assigned_to ?: $by?->id),
                'website' => $c->website ?: $lead->website, 'city' => $c->city ?: $lead->city, 'province' => $c->province ?: $lead->province,
                'crm_status' => $c->crm_status ?: 'active', 'lead_id' => $c->lead_id ?: $lead->id]));
            [$first, $last] = array_pad(preg_split('/\s+/', trim($lead->name), 2), 2, null);
            $exists = $lead->email ? $c->people()->whereRaw('LOWER(email) = ?', [Str::lower($lead->email)])->exists() : false;
            if (! $exists) {
                Person::query()->create(['contact_id' => $c->id, 'first_name' => $first, 'last_name' => $last, 'job_title' => $lead->title, 'email' => $lead->email,
                    'phone' => $lead->phone, 'is_primary' => ! $c->people()->exists(), 'gets_invoices' => ! $c->people()->exists(), 'gets_contracts' => ! $c->people()->exists()]);
            }
            $lead->update(['contact_id' => $c->id, 'converted_at' => now(), 'is_lost' => false, 'is_junk' => false]);
            $lead->proposals()->whereNull('contact_id')->update(['contact_id' => $c->id]);
            \App\Models\Crm\Activity::query()->where('subject_type', 'lead')->where('subject_id', $lead->id)->get()
                ->each(fn ($a) => $a->replicate()->fill(['subject_type' => 'customer', 'subject_id' => $c->id])->save());
            \App\Models\Crm\Reminder::query()->where('subject_type', 'lead')->where('subject_id', $lead->id)->whereNull('done_at')
                ->update(['subject_type' => 'customer', 'subject_id' => $c->id]);
            $this->activities->log('lead', $lead->id, 'system', 'Won: converted to customer '.$c->name, null, $by);
            $this->activities->log('customer', $c->id, 'system', 'Became a customer (lead '.$lead->reference.')', null, $by);

            return $c->fresh();
        });
    }

    // ---------------------------------------------------------------- automatic leads

    /** A practice / pharmacy / partner applying on /for-providers is a lead for the sales team. */
    public function fromProviderApplication(ProviderApplication $app): ?Lead
    {
        if (Lead::query()->where('origin_type', ProviderApplication::class)->where('origin_id', $app->id)->exists()) {
            return null;
        }
        $segment = match ($app->type) {
            ProviderApplication::TYPE_PHARMACY => 'pharmacy',
            ProviderApplication::TYPE_CLINIC => 'clinic',
            ProviderApplication::TYPE_DOCTOR => 'practice',
            default => $this->segmentFromNotes((string) $app->notes),
        };
        $lead = $this->create(['name' => $app->contact_name ?: $app->business_name, 'company' => $app->business_name, 'email' => $app->email, 'phone' => $app->phone,
            'segment' => $segment, 'source_id' => LeadSource::idFor('Provider application'), 'consent' => true,
            'description' => trim('Applied to join as: '.($app->notes ?: $app->type).($app->registration_no ? "\nRegistration no: ".$app->registration_no : '').($app->hpcsa_sapc_no ? "\nHPCSA / SAPC: ".$app->hpcsa_sapc_no : ''))],
            null, ProviderApplication::class, $app->id);
        Crm::notify(Crm::staff(), 'New provider lead: '.$lead->label(), 'From a provider application on the website.', LeadResource::getUrl('index', ['search' => $lead->reference], panel: 'admin'));

        return $lead;
    }

    /** "Other" applications: guess the type of business from what they wrote. */
    private function segmentFromNotes(string $notes): string
    {
        $n = Str::lower($notes);

        return match (true) {
            str_contains($n, 'shuttle') || str_contains($n, 'transport') => 'transport',
            (bool) preg_match('/radiolog|x-?ray|imaging|\bmri\b|\bct scan|ultrasound/', $n) => 'radiology',
            (bool) preg_match('/\blab\b|laborator|patholog/', $n) => 'lab',
            str_contains($n, 'hospital') => 'hospital',
            default => 'partner',
        };
    }

    public function fromContactMessage(ContactMessage $m, array $d, ?User $by): Lead
    {
        if ($existing = Lead::query()->where('origin_type', ContactMessage::class)->where('origin_id', $m->id)->first()) {
            throw ValidationException::withMessages(['message' => 'This message is already lead '.$existing->reference.'.']);
        }

        return $this->create(['name' => $m->name, 'email' => $m->email, 'phone' => $m->phone, 'source_id' => LeadSource::idFor('Website enquiry'), 'consent' => true,
            'description' => trim(($m->subject ? $m->subject."\n\n" : '').$m->message)] + $d, $by, ContactMessage::class, $m->id);
    }

    private function clean(array $d): array
    {
        foreach (['name', 'company', 'title', 'email', 'phone', 'website', 'city', 'description'] as $k) {
            if (array_key_exists($k, $d)) {
                $d[$k] = is_string($d[$k]) ? (trim($d[$k]) ?: null) : $d[$k];
            }
        }
        if (! empty($d['email'])) {
            $d['email'] = Str::lower($d['email']);
            if (! filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['email' => 'Enter a valid email address.']);
            }
        }
        if (! empty($d['website']) && ! preg_match('#^https?://#i', $d['website'])) {
            $d['website'] = 'https://'.$d['website'];
        }
        if (array_key_exists('value', $d)) {
            $d['value'] = $d['value'] === null || $d['value'] === '' ? null : round(max((float) $d['value'], 0), 2);
        }
        if (isset($d['segment']) && ! array_key_exists($d['segment'], Crm::SEGMENTS)) {
            $d['segment'] = null;
        }
        if (array_key_exists('department_id', $d)) {
            if (! DepartmentService::ready()) {
                unset($d['department_id']);
            } else {
                $d['department_id'] = ! empty($d['department_id']) && Department::query()->whereKey((int) $d['department_id'])->exists() ? (int) $d['department_id'] : null;
            }
        }
        if (array_key_exists('campaign_id', $d)) {
            if (! \App\Services\Marketing\Marketing::ready()) {
                unset($d['campaign_id']);
            } else {
                $d['campaign_id'] = ! empty($d['campaign_id']) && \App\Models\Marketing\Campaign::query()->whereKey((int) $d['campaign_id'])->exists() ? (int) $d['campaign_id'] : null;
            }
        }

        return $d;
    }
}
