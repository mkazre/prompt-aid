<?php

namespace App\Services\Marketing;

use App\Models\Crm\Activity;
use App\Models\Crm\Lead;
use App\Models\Marketing\Enrollment;
use App\Models\Marketing\Message;
use App\Models\Marketing\Sequence;
use App\Models\Marketing\Suppression;
use App\Models\User;
use App\Services\Crm\ActivityService;
use App\Services\Crm\Crm;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Email sequences: follow-up emails to a lead, a number of days apart. A lead stops getting them as soon as
 * someone on the team logs a call, meeting, email or visit with them (they are talking to a person now),
 * they become a customer, are marked lost / junk, or unsubscribe.
 */
class SequenceService
{
    public const MAX_STEPS = 10;

    /** Staff activities that mean "a person is handling this lead now". */
    public const HUMAN_KINDS = ['call', 'meeting', 'email', 'visit'];

    public function __construct(private MarketingMailer $mailer, private ActivityService $activities) {}

    public function save(Sequence $s, array $d, ?User $by): Sequence
    {
        if (! Marketing::can('manage', $by)) {
            throw ValidationException::withMessages(['name' => 'You may not change sequences.']);
        }
        $name = trim((string) ($d['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Give the sequence a name.']);
        }
        if (Sequence::query()->whereKeyNot($s->id ?? 0)->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => 'There is already a sequence called '.$name.'.']);
        }
        $steps = array_values(array_filter((array) ($d['steps'] ?? []), fn ($x) => is_array($x) && (trim((string) ($x['subject'] ?? '')) !== '' || trim(strip_tags((string) ($x['body'] ?? ''))) !== '')));
        if (! $steps) {
            throw ValidationException::withMessages(['steps' => 'Add at least one email.']);
        }
        if (count($steps) > self::MAX_STEPS) {
            throw ValidationException::withMessages(['steps' => 'A sequence can have up to '.self::MAX_STEPS.' emails.']);
        }
        foreach ($steps as $i => $x) {
            if (trim((string) ($x['subject'] ?? '')) === '' || trim(strip_tags((string) ($x['body'] ?? ''))) === '') {
                throw ValidationException::withMessages(['steps' => 'Email '.($i + 1).' needs a subject and text.']);
            }
        }
        $trigger = array_key_exists($d['trigger'] ?? '', Sequence::TRIGGERS) ? $d['trigger'] : 'manual';
        $rules = [
            'segments' => array_values(array_intersect((array) ($d['trigger_segments'] ?? []), array_keys(Crm::SEGMENTS))),
            'source_ids' => array_values(array_map('intval', array_filter((array) ($d['trigger_source_ids'] ?? []), 'is_numeric'))),
        ];

        return DB::transaction(function () use ($s, $d, $by, $name, $steps, $trigger, $rules) {
            $s->fill([
                'name' => mb_substr($name, 0, 120), 'description' => mb_substr(trim((string) ($d['description'] ?? '')), 0, 255) ?: null,
                'trigger' => $trigger, 'trigger_rules' => $trigger === 'new_lead' ? $rules : null,
                'campaign_id' => ! empty($d['campaign_id']) ? (int) $d['campaign_id'] : null,
                'is_active' => array_key_exists('is_active', $d) ? (bool) $d['is_active'] : ($s->exists ? $s->is_active : true),
            ]);
            if (! $s->exists) {
                $s->created_by = $by?->id;
            }
            $s->save();
            $s->steps()->delete();
            foreach ($steps as $i => $x) {
                $s->steps()->create([
                    'position' => $i + 1, 'delay_days' => max(0, min(365, (int) ($x['delay_days'] ?? 0))),
                    'subject' => mb_substr(trim((string) $x['subject']), 0, 190), 'body' => MarketingMailer::clean($x['body']),
                ]);
            }
            // Running enrolments past the new last step are finished.
            $s->enrollments()->where('status', 'active')->where('steps_sent', '>=', count($steps))
                ->update(['status' => 'completed', 'next_at' => null, 'updated_at' => now()]);

            return $s->fresh('steps');
        });
    }

    /** Why this lead can't get a sequence, or null. */
    public static function blocker(Lead $l): ?string
    {
        if (! $l->email || ! filter_var($l->email, FILTER_VALIDATE_EMAIL)) {
            return 'has no email address';
        }
        if (! $l->consent_at) {
            return 'has not agreed to be contacted (POPIA)';
        }
        if ($l->contact_id) {
            return 'is already a customer';
        }
        if ($l->is_lost || $l->is_junk) {
            return 'is marked lost or junk';
        }
        if (Suppression::has($l->email)) {
            return 'unsubscribed from our emails';
        }

        return null;
    }

    public function enroll(Sequence $s, Lead $l, ?User $by): Enrollment
    {
        if (! $s->is_active) {
            throw ValidationException::withMessages(['sequence_id' => $s->name.' is switched off.']);
        }
        $first = $s->steps()->first();
        if (! $first) {
            throw ValidationException::withMessages(['sequence_id' => $s->name.' has no emails.']);
        }
        if ($why = self::blocker($l)) {
            throw ValidationException::withMessages(['lead' => $l->label().' '.$why.'.']);
        }
        if (Enrollment::query()->where('sequence_id', $s->id)->where('lead_id', $l->id)->exists()) {
            throw ValidationException::withMessages(['lead' => $l->label().' has already been in '.$s->name.'.']);
        }
        // One sequence at a time, so nobody gets two streams of follow-ups.
        if ($other = Enrollment::query()->with('sequence')->where('lead_id', $l->id)->where('status', 'active')->first()) {
            throw ValidationException::withMessages(['lead' => $l->label().' is already getting the "'.$other->sequence?->name.'" emails.']);
        }
        $e = Enrollment::query()->create([
            'sequence_id' => $s->id, 'lead_id' => $l->id, 'steps_sent' => 0, 'status' => 'active',
            'next_at' => now()->addDays($first->delay_days), 'enrolled_by' => $by?->id,
        ]);
        $this->activities->log('lead', $l->id, 'system', 'Added to email sequence: '.$s->name, null, $by);

        return $e;
    }

    /** Many leads at once: returns [added, skipped reasons]. */
    public function enrollMany(Sequence $s, iterable $leads, ?User $by): array
    {
        $added = 0;
        $skipped = [];
        foreach ($leads as $l) {
            try {
                $this->enroll($s, $l, $by);
                $added++;
            } catch (ValidationException $e) {
                $skipped[] = collect($e->errors())->flatten()->first();
            }
        }

        return [$added, $skipped];
    }

    /** A new lead joins every "new lead" sequence it matches (quietly skipped when it can't). */
    public function onLeadCreated(Lead $l): void
    {
        foreach (Sequence::query()->where('is_active', true)->where('trigger', 'new_lead')->get() as $s) {
            $r = $s->trigger_rules ?? [];
            if (! empty($r['segments']) && ! in_array($l->segment, $r['segments'], true)) {
                continue;
            }
            if (! empty($r['source_ids']) && ! in_array((int) $l->source_id, array_map('intval', $r['source_ids']), true)) {
                continue;
            }
            if (self::blocker($l)) {
                continue;
            }
            try {
                $this->enroll($s, $l, null);
            } catch (ValidationException) {
                // already in it
            }
        }
    }

    public function stop(Enrollment $e, string $reason, ?User $by = null): void
    {
        if ($e->status !== 'active') {
            return;
        }
        $e->update(['status' => 'stopped', 'stop_reason' => mb_substr($reason, 0, 190), 'next_at' => null]);
        if ($by) {
            $this->activities->log('lead', $e->lead_id, 'system', 'Email sequence stopped: '.$e->sequence->name, $reason, $by);
        }
    }

    /** Why a running enrolment should stop now, or null. */
    public function stopReason(Enrollment $e): ?string
    {
        $l = $e->lead;
        if (! $l) {
            return 'Lead deleted';
        }
        if ($l->contact_id) {
            return 'Became a customer';
        }
        if ($l->is_lost || $l->is_junk) {
            return $l->is_junk ? 'Marked junk' : 'Marked lost';
        }
        if (! $l->email || Suppression::has($l->email)) {
            return 'Unsubscribed';
        }
        $talked = Activity::query()->where('subject_type', 'lead')->where('subject_id', $l->id)->whereNotNull('user_id')
            ->whereIn('kind', self::HUMAN_KINDS)->where('occurred_at', '>=', $e->created_at)->latest('occurred_at')->first();
        if ($talked) {
            return 'The team is in touch ('.$talked->kind.' logged '.$talked->occurred_at->format('j M').')';
        }

        return null;
    }

    /** Background: send the next email of every enrolment that is due (within the shared hourly limit). */
    public function process(int $batch = 40): array
    {
        $lock = Cache::lock('marketing.sequences', 300);
        if (! $lock->get()) {
            return ['sent' => 0, 'stopped' => 0, 'completed' => 0];
        }
        $out = ['sent' => 0, 'stopped' => 0, 'completed' => 0];
        try {
            $room = min($batch, CampaignService::allowance());
            if ($room <= 0 || ! MarketingMailer::configured()) {
                return $out;
            }
            $due = Enrollment::query()->with(['lead', 'sequence.steps', 'sequence.campaign'])->where('status', 'active')
                ->where('next_at', '<=', now())->orderBy('next_at')->limit($room)->get();
            foreach ($due as $e) {
                if ($why = $this->stopReason($e)) {
                    $this->stop($e, $why);
                    $out['stopped']++;

                    continue;
                }
                if (! $e->sequence->is_active) {
                    continue; // paused: waits until it is switched back on
                }
                $steps = $e->sequence->steps->values();
                $step = $steps->get($e->steps_sent);
                if (! $step) {
                    $e->update(['status' => 'completed', 'next_at' => null]);
                    $out['completed']++;

                    continue;
                }
                $this->sendStep($e, $step);
                $out['sent']++;
                $next = $steps->get($e->steps_sent + 1);
                $e->update(['steps_sent' => $e->steps_sent + 1, 'next_at' => $next ? now()->addDays(max(1, $next->delay_days)) : null,
                    'status' => $next ? 'active' : 'completed']);
                if (! $next) {
                    $out['completed']++;
                }
            }

            return $out;
        } finally {
            $lock->release();
        }
    }

    private function sendStep(Enrollment $e, \App\Models\Marketing\SequenceStep $step): void
    {
        $l = $e->lead;
        $m = Message::query()->create([
            'token' => MarketingMailer::newToken(), 'enrollment_id' => $e->id, 'step' => $step->position,
            'email' => \Illuminate\Support\Str::lower($l->email), 'name' => $l->name, 'recipient_type' => 'lead', 'recipient_id' => $l->id,
            'lead_id' => $l->id, 'status' => 'queued',
        ]);
        $to = ['email' => $m->email, 'name' => $l->name, 'first_name' => $l->name ? strtok($l->name, ' ') : null, 'company' => $l->company];
        $subject = MarketingMailer::merge($step->subject, $to, false);
        try {
            $html = $this->mailer->render($step->body, $to, $m, $e->sequence->campaign?->code, MarketingMailer::why('lead'));
            $this->mailer->send($m->email, $subject, $html, route('mkt.unsubscribe', $m->token));
            $m->update(['status' => 'sent', 'sent_at' => now()]);
            // On the lead's timeline (a system entry: an automatic email doesn't count as the team being in touch).
            $this->activities->log('lead', $l->id, 'system', 'Sequence email '.$step->position.': '.$subject, null, null);
        } catch (\Throwable $ex) {
            report($ex);
            $m->update(['status' => 'failed', 'error' => mb_substr($ex->getMessage(), 0, 250)]);
        }
    }

    public static function stats(Sequence $s): array
    {
        $m = Message::query()->whereIn('enrollment_id', Enrollment::query()->where('sequence_id', $s->id)->select('id'));
        $sent = (clone $m)->where('status', 'sent')->count();

        return [
            'active' => $s->enrollments()->where('status', 'active')->count(), 'completed' => $s->enrollments()->where('status', 'completed')->count(),
            'stopped' => $s->enrollments()->where('status', 'stopped')->count(), 'sent' => $sent,
            'open_rate' => $sent ? round((clone $m)->whereNotNull('opened_at')->count() / $sent * 100, 1) : null,
            'click_rate' => $sent ? round((clone $m)->whereNotNull('clicked_at')->count() / $sent * 100, 1) : null,
            'converted' => $s->enrollments()->whereHas('lead', fn ($q) => $q->whereNotNull('contact_id'))->count(),
        ];
    }
}
