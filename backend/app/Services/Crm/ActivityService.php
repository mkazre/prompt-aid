<?php

namespace App\Services\Crm;

use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Models\Accounting\Contact;
use App\Models\Crm\Activity;
use App\Models\Crm\Lead;
use App\Models\Crm\Reminder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** The timeline (notes, calls, meetings) and follow-up reminders on leads and customers. */
class ActivityService
{
    public const SUBJECTS = ['lead', 'customer', 'opportunity'];

    public function log(string $type, int $id, string $kind, string $summary, ?string $body, ?User $by, ?string $outcome = null, ?string $at = null): Activity
    {
        if (! in_array($type, self::SUBJECTS, true)) {
            throw ValidationException::withMessages(['subject' => 'Unknown record.']);
        }
        $when = $at ? Carbon::parse($at) : now();
        if ($when->gt(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['occurred_at' => 'An activity can\'t be in the future: add a reminder instead.']);
        }
        $a = Activity::query()->create(['subject_type' => $type, 'subject_id' => $id, 'kind' => array_key_exists($kind, Activity::KINDS) ? $kind : 'note',
            'summary' => mb_substr(trim($summary), 0, 255) ?: Activity::KINDS[$kind] ?? 'Note', 'body' => $body ? trim($body) : null,
            'outcome' => $outcome && array_key_exists($outcome, Activity::OUTCOMES) ? $outcome : null, 'occurred_at' => $when, 'user_id' => $by?->id]);
        if ($kind !== 'system') {
            if ($type === 'lead') {
                Lead::query()->whereKey($id)->update(['last_contacted_at' => $when]);
            } elseif ($type === 'opportunity') {
                $o = \App\Models\Sales\Opportunity::query()->find($id);
                $o?->forceFill(['last_activity_at' => $when])->saveQuietly();
                if ($o) {
                    Contact::query()->whereKey($o->contact_id)->update(['last_activity_at' => $when]);
                }
            } else {
                Contact::query()->whereKey($id)->update(['last_activity_at' => $when]);
            }
        }

        return $a;
    }

    /** Staff log a call / meeting / note, optionally with a follow-up reminder. */
    public function record(string $type, int $id, array $d, User $by): Activity
    {
        if (trim((string) ($d['summary'] ?? '')) === '') {
            throw ValidationException::withMessages(['summary' => 'Say what happened.']);
        }
        $a = $this->log($type, $id, $d['kind'] ?? 'note', $d['summary'], $d['body'] ?? null, $by, $d['outcome'] ?? null, $d['occurred_at'] ?? null);
        if (! empty($d['follow_up_at'])) {
            $this->remind($type, $id, ['remind_at' => $d['follow_up_at'], 'note' => $d['follow_up_note'] ?? ('Follow up: '.$a->summary), 'user_id' => $d['follow_up_user_id'] ?? $by->id], $by);
        }

        return $a;
    }

    public function remind(string $type, int $id, array $d, User $by): Reminder
    {
        $at = Carbon::parse($d['remind_at'] ?? now());
        if ($at->lt(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['remind_at' => 'Choose a time in the future.']);
        }
        if (trim((string) ($d['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'What should you be reminded about?']);
        }
        $user = User::query()->find($d['user_id'] ?? $by->id) ?? $by;
        if (! Crm::can('view', $user) && ! \App\Services\Sales\Sales::can('view', $user)) {
            throw ValidationException::withMessages(['user_id' => $user->name.' has no CRM access.']);
        }

        return Reminder::query()->create(['subject_type' => $type, 'subject_id' => $id, 'user_id' => $user->id, 'remind_at' => $at,
            'note' => mb_substr(trim($d['note']), 0, 255), 'created_by' => $by->id]);
    }

    public function done(Reminder $r, User $by): Reminder
    {
        if ($r->user_id !== $by->id && ! Crm::can('manage', $by)) {
            throw ValidationException::withMessages(['reminder' => 'This reminder is not yours.']);
        }
        $r->update(['done_at' => $r->done_at ? null : now()]);

        return $r;
    }

    /** Tick: tell people about reminders that have come due (once each). */
    public function sendDue(): int
    {
        $n = 0;
        Reminder::query()->whereNull('done_at')->whereNull('notified_at')->where('remind_at', '<=', now())->with('user')->orderBy('remind_at')->limit(200)->get()
            ->each(function (Reminder $r) use (&$n) {
                $url = match ($r->subject_type) {
                    'lead' => LeadResource::getUrl('index', ['search' => Lead::query()->whereKey($r->subject_id)->value('reference')], panel: 'admin'),
                    'opportunity' => \App\Filament\Resources\Sales\Opportunities\OpportunityResource::getUrl('edit', ['record' => $r->subject_id], panel: 'admin'),
                    default => CustomerResource::getUrl('edit', ['record' => $r->subject_id], panel: 'admin'),
                };
                Crm::notify($r->user, 'Reminder: '.$r->note, $r->subjectLabel().' · '.$r->remind_at->format('D j M H:i'), $url, 'warning', 'heroicon-o-bell-alert');
                $r->update(['notified_at' => now()]);
                $n++;
            });

        return $n;
    }
}
