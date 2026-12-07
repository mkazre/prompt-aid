<?php

namespace App\Services\Marketing;

use App\Models\Accounting\Contact;
use App\Models\Crm\Lead;
use App\Models\Crm\Person;
use App\Models\Marketing\Segment;
use App\Models\Marketing\Suppression;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Services\Crm\Crm;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Who a campaign goes to. Rules:
 *   audiences: leads | customers | newsletter (one or more)
 *   segments, provinces: business type / province filters (leads and customers; not the newsletter)
 *   lead_status_ids, lead_source_ids, include_lost, lead_campaign_id: lead filters
 *   customer_statuses: customer filter (prospect | active | at_risk | churned)
 * Leads must have agreed to be contacted (POPIA); the do-not-email list and newsletter unsubscribes are always left out.
 */
class SegmentService
{
    public const RULE_KEYS = ['audiences', 'segments', 'provinces', 'lead_status_ids', 'lead_source_ids', 'include_lost', 'lead_campaign_id', 'customer_statuses'];

    public function save(Segment $s, array $d, ?User $by): Segment
    {
        if (! Marketing::can('manage', $by)) {
            throw ValidationException::withMessages(['name' => 'You may not change segments.']);
        }
        $name = trim((string) ($d['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Give the segment a name.']);
        }
        if (Segment::query()->whereKeyNot($s->id ?? 0)->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => 'There is already a segment called '.$name.'.']);
        }
        $rules = self::clean($d);
        if (! $rules['audiences']) {
            throw ValidationException::withMessages(['audiences' => 'Choose at least one list: leads, customer contacts or newsletter subscribers.']);
        }
        $s->fill(['name' => mb_substr($name, 0, 80), 'description' => isset($d['description']) ? mb_substr(trim((string) $d['description']), 0, 255) ?: null : $s->description, 'rules' => $rules]);
        if (! $s->exists) {
            $s->created_by = $by?->id;
        }
        $s->save();

        return $s;
    }

    public static function clean(array $d): array
    {
        $ints = fn ($v) => array_values(array_unique(array_map('intval', array_filter((array) ($v ?? []), fn ($x) => is_numeric($x)))));
        $pick = fn ($v, array $allowed) => array_values(array_intersect(array_map('strval', (array) ($v ?? [])), $allowed));

        return [
            'audiences' => $pick($d['audiences'] ?? [], array_keys(Segment::AUDIENCES)),
            'segments' => $pick($d['segments'] ?? [], array_keys(Crm::SEGMENTS)),
            'provinces' => $pick($d['provinces'] ?? [], array_keys(Crm::PROVINCES)),
            'lead_status_ids' => $ints($d['lead_status_ids'] ?? []),
            'lead_source_ids' => $ints($d['lead_source_ids'] ?? []),
            'include_lost' => (bool) ($d['include_lost'] ?? false),
            'lead_campaign_id' => ! empty($d['lead_campaign_id']) ? (int) $d['lead_campaign_id'] : null,
            'customer_statuses' => $pick($d['customer_statuses'] ?? [], array_keys(Crm::CUSTOMER_STATUSES)),
        ];
    }

    /**
     * Everyone the rules reach, one row per email address (a lead first, then a customer contact, then a subscriber).
     *
     * @return Collection<int, array{email: string, name: ?string, first_name: ?string, company: ?string, type: string, id: int, lead_id: ?int, contact_id: ?int}>
     */
    public function recipients(array $rules): Collection
    {
        $r = self::clean($rules);
        $out = [];
        $add = function (?string $email, array $row) use (&$out) {
            $email = Str::lower(trim((string) $email));
            if ($email === '' || isset($out[$email]) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $out[$email] = $row + ['email' => $email, 'first_name' => $name !== '' ? Str::before($name, ' ') : null, 'lead_id' => null, 'contact_id' => null, 'company' => null];
        };

        if (in_array('leads', $r['audiences'], true)) {
            Lead::query()->whereNotNull('email')->where('email', '!=', '')->whereNotNull('consent_at')->where('is_junk', false)
                ->when(! $r['include_lost'], fn ($q) => $q->where('is_lost', false))
                ->when($r['segments'], fn ($q) => $q->whereIn('segment', $r['segments']))
                ->when($r['provinces'], fn ($q) => $q->whereIn('province', $r['provinces']))
                ->when($r['lead_status_ids'], fn ($q) => $q->whereIn('status_id', $r['lead_status_ids']))
                ->when($r['lead_source_ids'], fn ($q) => $q->whereIn('source_id', $r['lead_source_ids']))
                ->when($r['lead_campaign_id'], fn ($q) => $q->where('campaign_id', $r['lead_campaign_id']))
                ->orderBy('id')->select(['id', 'name', 'company', 'email', 'contact_id'])
                ->chunk(500, function ($leads) use ($add) {
                    foreach ($leads as $l) {
                        $add($l->email, ['type' => 'lead', 'id' => $l->id, 'name' => $l->name, 'company' => $l->company, 'lead_id' => $l->id, 'contact_id' => $l->contact_id]);
                    }
                });
        }

        if (in_array('customers', $r['audiences'], true)) {
            $contacts = Contact::query()->whereIn('type', ['customer', 'both'])->where('is_active', true)
                ->when($r['segments'], fn ($q) => $q->whereIn('segment', $r['segments']))
                ->when($r['provinces'], fn ($q) => $q->whereIn('province', $r['provinces']))
                ->when($r['customer_statuses'], fn ($q) => $q->whereIn('crm_status', $r['customer_statuses']))
                ->orderBy('id')->get(['id', 'name', 'email']);
            $people = Person::query()->whereIn('contact_id', $contacts->pluck('id'))->where('is_active', true)->whereNotNull('email')->where('email', '!=', '')
                ->orderByDesc('is_primary')->orderBy('id')->get()->groupBy('contact_id');
            foreach ($contacts as $c) {
                $list = $people->get($c->id, collect());
                foreach ($list as $p) {
                    $add($p->email, ['type' => 'person', 'id' => $p->id, 'name' => trim($p->first_name.' '.$p->last_name), 'company' => $c->name, 'contact_id' => $c->id]);
                }
                if ($list->isEmpty() && $c->email) {
                    $add($c->email, ['type' => 'contact', 'id' => $c->id, 'name' => null, 'company' => $c->name, 'contact_id' => $c->id]);
                }
            }
        }

        if (in_array('newsletter', $r['audiences'], true) && ! $r['segments'] && ! $r['provinces']) {
            NewsletterSubscriber::query()->whereNull('unsubscribed_at')->orderBy('id')->select(['id', 'email', 'name'])
                ->chunk(500, function ($subs) use ($add) {
                    foreach ($subs as $s) {
                        $add($s->email, ['type' => 'subscriber', 'id' => $s->id, 'name' => $s->name]);
                    }
                });
        }

        if (! $out) {
            return collect();
        }
        // Never: the do-not-email list, and anyone who unsubscribed from the newsletter.
        $blocked = collect(array_chunk(array_keys($out), 500))->flatMap(fn ($chunk) => Suppression::query()->whereIn('email', $chunk)->pluck('email')
            ->merge(NewsletterSubscriber::query()->whereIn('email', $chunk)->whereNotNull('unsubscribed_at')->pluck('email')))
            ->map(fn ($e) => Str::lower($e))->flip();

        return collect($out)->reject(fn ($row, $email) => isset($blocked[$email]))->values();
    }

    public function count(array $rules): int
    {
        return $this->recipients($rules)->count();
    }

    /** Short plain-language summary of the rules. */
    public static function describe(array $rules): string
    {
        $r = self::clean($rules);
        $parts = [implode(' + ', array_map(fn ($a) => ['leads' => 'Leads', 'customers' => 'Customer contacts', 'newsletter' => 'Newsletter'][$a], $r['audiences'])) ?: 'Nobody'];
        if ($r['segments']) {
            $parts[] = implode(', ', array_map(fn ($s) => Crm::SEGMENTS[$s] ?? $s, $r['segments']));
        }
        if ($r['provinces']) {
            $parts[] = implode(', ', array_map(fn ($p) => Crm::PROVINCES[$p] ?? $p, $r['provinces']));
        }
        if ($r['customer_statuses']) {
            $parts[] = 'customers: '.implode(', ', array_map(fn ($s) => Crm::CUSTOMER_STATUSES[$s] ?? $s, $r['customer_statuses']));
        }
        if ($r['lead_status_ids'] || $r['lead_source_ids'] || $r['lead_campaign_id']) {
            $parts[] = 'filtered leads';
        }

        return implode(' · ', $parts);
    }
}
