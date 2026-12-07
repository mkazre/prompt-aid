<?php

namespace App\Services\Marketing;

use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadSource;
use App\Models\Marketing\Sequence;
use App\Models\Marketing\SignupForm;
use App\Models\Marketing\Suppression;
use App\Models\User;
use App\Services\Crm\ActivityService;
use App\Services\Crm\Crm;
use App\Services\Crm\LeadService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Website sign-up forms (/join/{slug}): each new business becomes a CRM lead tagged to the form's campaign. */
class FormService
{
    public const SOURCE = 'Website form';

    public const RESERVED = ['admin', 'staff', 'login'];

    public function __construct(private LeadService $leads, private ActivityService $activities, private SequenceService $sequences) {}

    public function save(SignupForm $f, array $d, ?User $by): SignupForm
    {
        if (! Marketing::can('manage', $by)) {
            throw ValidationException::withMessages(['title' => 'You may not change sign-up forms.']);
        }
        $title = trim((string) ($d['title'] ?? ''));
        if ($title === '') {
            throw ValidationException::withMessages(['title' => 'Give the form a heading.']);
        }
        $slug = Str::slug((string) (($d['slug'] ?? '') ?: $title));
        if ($slug === '' || strlen($slug) > 60) {
            throw ValidationException::withMessages(['slug' => 'Use a short web address of letters, numbers and dashes.']);
        }
        if (in_array($slug, self::RESERVED, true) || SignupForm::query()->whereKeyNot($f->id ?? 0)->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['slug' => '/join/'.$slug.' is already taken.']);
        }
        $seqId = ! empty($d['sequence_id']) ? (int) $d['sequence_id'] : null;
        if ($seqId && ! Sequence::query()->whereKey($seqId)->exists()) {
            throw ValidationException::withMessages(['sequence_id' => 'Choose a sequence.']);
        }
        $f->fill([
            'slug' => $slug, 'title' => mb_substr($title, 0, 120), 'intro' => $d['intro'] ?? null,
            'button_label' => mb_substr(trim((string) ($d['button_label'] ?? '')), 0, 40) ?: 'Send',
            'thank_you' => $d['thank_you'] ?? null,
            'fields' => array_values(array_intersect((array) ($d['fields'] ?? []), array_keys(SignupForm::FIELDS))),
            'default_segment' => array_key_exists($d['default_segment'] ?? '', Crm::SEGMENTS) ? $d['default_segment'] : null,
            'campaign_id' => ! empty($d['campaign_id']) ? (int) $d['campaign_id'] : null, 'sequence_id' => $seqId,
            'assigned_to' => ! empty($d['assigned_to']) ? (int) $d['assigned_to'] : null,
            'is_active' => array_key_exists('is_active', $d) ? (bool) $d['is_active'] : ($f->exists ? $f->is_active : true),
        ]);
        if (! $f->exists) {
            $f->created_by = $by?->id;
        }
        $f->save();

        return $f;
    }

    /**
     * A visitor sent the form. A business we already know is not captured twice: the existing lead gets a note
     * (and the team is told). Returns the lead (new or existing), or null when it matched a customer.
     */
    public function submit(SignupForm $f, array $d): ?Lead
    {
        $d['email'] = Str::lower(trim((string) ($d['email'] ?? '')));
        $segment = $f->shows('segment') && array_key_exists($d['segment'] ?? '', Crm::SEGMENTS) ? $d['segment'] : $f->default_segment;
        $message = $f->shows('message') ? trim((string) ($d['message'] ?? '')) : '';
        $note = 'Sent the website form "'.$f->title.'"'.($message !== '' ? ":\n\n".$message : '.');
        $assignee = $f->assigned_to && ($u = User::query()->find($f->assigned_to)) && $u->status === 'active' ? $u : null;

        return DB::transaction(function () use ($f, $d, $segment, $note, $assignee) {
            SignupForm::query()->whereKey($f->id)->increment('submissions');
            // They have just agreed again: an old unsubscribe no longer applies.
            Suppression::query()->where('email', $d['email'])->where('reason', 'unsubscribed')->delete();

            $existing = Lead::query()->whereRaw('LOWER(email) = ?', [$d['email']])->where('is_junk', false)->latest('id')->first();
            if ($existing) {
                $this->activities->log('lead', $existing->id, 'system', 'Website form: '.$f->title, $note, null);
                $existing->forceFill(['consent_at' => $existing->consent_at ?? now()])->save();
                Crm::notify($existing->assigned_to ? User::query()->find($existing->assigned_to) : ($assignee ?? Crm::staff()),
                    'Form filled in again: '.$existing->label(), $f->title, LeadResource::getUrl('index', ['search' => $existing->reference], panel: 'admin'));
                $this->joinSequence($f, $existing->fresh());

                return $existing;
            }
            if ($this->leads->duplicates(['company' => $d['company'] ?? null, 'email' => $d['email'], 'phone' => $d['phone'] ?? null])) {
                // A customer (or a lead under another email): don't make a second record; tell the team.
                Crm::notify($assignee ?? Crm::staff(), 'Website form from a known business: '.($d['company'] ?? $d['email']),
                    ($d['name'] ?? '').' · '.$d['email'].($d['phone'] ?? '' ? ' · '.$d['phone'] : '').' · '.$f->title);

                return null;
            }
            $lead = $this->leads->create([
                'name' => $d['name'], 'company' => $d['company'] ?? null, 'email' => $d['email'],
                'title' => $f->shows('title') ? ($d['title'] ?? null) : null, 'phone' => $f->shows('phone') ? ($d['phone'] ?? null) : null,
                'segment' => $segment, 'city' => $f->shows('city') ? ($d['city'] ?? null) : null,
                'province' => $f->shows('province') && array_key_exists($d['province'] ?? '', Crm::PROVINCES) ? $d['province'] : null,
                'description' => $note, 'consent' => true,
                'source_id' => LeadSource::idFor(self::SOURCE), 'assigned_to' => $assignee?->id,
            ], null, 'form', $f->id);
            if ($f->campaign_id) {
                $lead->forceFill(['campaign_id' => $f->campaign_id])->save();
            }
            if (! $assignee) {
                Crm::notify(Crm::staff(), 'New lead from the website: '.$lead->label(), $f->title, LeadResource::getUrl('index', ['search' => $lead->reference], panel: 'admin'));
            }
            if ($f->sequence_id) {
                $this->joinSequence($f, $lead);
            } else {
                $this->sequences->onLeadCreated($lead->fresh());
            }

            return $lead;
        });
    }

    private function joinSequence(SignupForm $f, Lead $l): void
    {
        if (! $f->sequence_id || ! ($s = $f->sequence) || ! $s->is_active || SequenceService::blocker($l)) {
            return;
        }
        if ($s->enrollments()->where('lead_id', $l->id)->exists()) {
            return;
        }
        try {
            $this->sequences->enroll($s, $l, null);
        } catch (ValidationException) {
            // not eligible: the lead is still captured
        }
    }
}
