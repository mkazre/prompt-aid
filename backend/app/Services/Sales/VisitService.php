<?php

namespace App\Services\Sales;

use App\Models\Accounting\Contact;
use App\Models\Sales\Opportunity;
use App\Models\Sales\Visit;
use App\Models\User;
use App\Services\Crm\ActivityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Field visits: a rep or officer plans a visit (to a customer, a prospect, a provider being onboarded or an outreach
 * venue), checks in on site (the phone's GPS is compared with the saved location) and checks out with the outcome,
 * which goes on the customer's, deal's or lead's timeline. A check-in also starts the officer's day if they forgot.
 */
class VisitService
{
    public function __construct(private ActivityService $activities) {}

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    /** Plans and checks visits for the whole team. */
    public static function manages(?User $u): bool
    {
        return $u && (Sales::can('manage', $u) || \App\Services\Crm\Crm::can('manage', $u));
    }

    /** Field staff: sales reps and CRM officers. */
    public static function fieldStaff(?User $u): bool
    {
        return $u && (Sales::can('view', $u) || \App\Services\Crm\Crm::can('view', $u));
    }

    /** Visits the user may see: managers see everyone's, reps and officers their own. */
    public static function visible(Builder $q, ?User $u = null): Builder
    {
        $u ??= Auth::user();
        if (! $u) {
            return $q->whereRaw('1 = 0');
        }

        return self::manages($u) || \App\Services\Field\Field::canTrack($u) ? $q : $q->where('user_id', $u->id);
    }

    /** People who can be sent on a visit. */
    public static function staffOptions(): array
    {
        return User::query()->where('status', 'active')->whereNotIn('role', \App\Services\Crm\Crm::NO_CRM_ROLES)->orderBy('name')->get()
            ->filter(fn (User $u) => self::fieldStaff($u))->pluck('name', 'id')->all();
    }

    public static function radius(): int
    {
        return max(50, (int) (Sales::settings()->sales_visit_radius ?? 300));
    }

    /** Metres between two points (haversine). */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    public function save(Visit $v, array $d, User $by): Visit
    {
        if (! self::fieldStaff($by)) {
            $this->fail('contact_id', 'Only the sales team and field officers plan visits.');
        }
        if ($v->exists && $v->status !== 'planned') {
            $this->fail('planned_at', 'Only a planned visit can be changed.');
        }
        if ($v->exists && $v->user_id !== $by->id && ! self::manages($by)) {
            $this->fail('planned_at', 'Only the person visiting or a manager can change this visit.');
        }
        $manager = self::manages($by);
        $userId = (int) ($d['user_id'] ?? $v->user_id ?? $by->id);
        if (! $manager && $userId !== $by->id) {
            $this->fail('user_id', 'Only a manager can plan visits for someone else.');
        }
        $rep = User::query()->find($userId);
        if (! $rep || ! self::fieldStaff($rep)) {
            $this->fail('user_id', 'The visit must be done by someone on the sales or field team.');
        }
        $kind = \App\Services\Field\Field::ready() ? (string) ($d['kind'] ?? $v->kind ?? 'customer') : 'customer';
        if (! array_key_exists($kind, Visit::KINDS)) {
            $this->fail('kind', 'Choose who the visit is to.');
        }
        $links = ['contact_id' => null, 'lead_id' => null, 'provider_application_id' => null, 'campaign_id' => null, 'venue_name' => null];
        $customer = null;
        if ($kind === 'customer') {
            $customer = Contact::query()->find($d['contact_id'] ?? $v->contact_id);
            if (! $customer || ! in_array($customer->type, ['customer', 'both'], true)) {
                $this->fail('contact_id', 'Choose the customer to visit.');
            }
            $links['contact_id'] = $customer->id;
        } elseif ($kind === 'lead') {
            $lead = \App\Models\Crm\Lead::query()->find($d['lead_id'] ?? $v->lead_id);
            if (! $lead || ! $lead->isOpen()) {
                $this->fail('lead_id', 'Choose an open lead (prospect) to visit.');
            }
            $links['lead_id'] = $lead->id;
        } elseif ($kind === 'provider') {
            $app = \App\Models\ProviderApplication::query()->find($d['provider_application_id'] ?? $v->provider_application_id);
            if (! $app || $app->status === \App\Models\ProviderApplication::STATUS_REJECTED) {
                $this->fail('provider_application_id', 'Choose the provider application this visit is for.');
            }
            $links['provider_application_id'] = $app->id;
            $links['lead_id'] = \App\Models\Crm\Lead::query()->where('origin_type', \App\Models\ProviderApplication::class)->where('origin_id', $app->id)->value('id');
        } else {
            $venue = trim((string) ($d['venue_name'] ?? $v->venue_name ?? ''));
            if (mb_strlen($venue) < 3) {
                $this->fail('venue_name', 'Name the outreach venue (e.g. Marabastad taxi rank).');
            }
            $links['venue_name'] = mb_substr($venue, 0, 160);
            if (! empty($d['campaign_id']) && \App\Services\Marketing\Marketing::ready()) {
                if (! \App\Models\Marketing\Campaign::query()->whereKey((int) $d['campaign_id'])->exists()) {
                    $this->fail('campaign_id', 'That campaign does not exist.');
                }
                $links['campaign_id'] = (int) $d['campaign_id'];
            }
        }
        $oppId = $kind === 'customer' && ! empty($d['opportunity_id']) ? (int) $d['opportunity_id'] : null;
        if ($oppId) {
            $o = Opportunity::query()->find($oppId);
            if (! $o || $o->contact_id !== $customer->id) {
                $this->fail('opportunity_id', 'That opportunity is for a different customer.');
            }
            if (! $manager && $o->owner_id !== $by->id) {
                $this->fail('opportunity_id', 'You can only link your own opportunities.');
            }
        }
        $purpose = trim((string) ($d['purpose'] ?? ''));
        if ($purpose === '') {
            $this->fail('purpose', 'What is the visit for? e.g. Product demo.');
        }
        if (empty($d['planned_at'])) {
            $this->fail('planned_at', 'When is the visit?');
        }
        $at = Carbon::parse($d['planned_at']);
        if ($at->lt(now()->startOfDay())) {
            $this->fail('planned_at', 'Plan visits for today or later.');
        }
        if ($at->gt(now()->addYear())) {
            $this->fail('planned_at', 'Plan visits up to a year ahead.');
        }

        $isNew = ! $v->exists;
        $v->fill(['user_id' => $userId, 'contact_id' => $links['contact_id'], 'opportunity_id' => $oppId, 'purpose' => mb_substr($purpose, 0, 160), 'planned_at' => $at]);
        if (\App\Services\Field\Field::ready()) {
            $v->fill(['kind' => $kind] + $links);
        }
        if ($isNew) {
            $v->fill(['status' => 'planned', 'created_by' => $by->id]);
        }
        $v->save();

        return $v->fresh(['customer', 'opportunity', 'user']);
    }

    /** Start the visit on site. Returns the visit; off_site says if the phone was too far from the customer. */
    public function checkIn(Visit $v, mixed $lat, mixed $lng, mixed $accuracy, User $by, bool $saveAsCustomerLocation = false): Visit
    {
        if ($v->user_id !== $by->id) {
            $this->fail('visit', 'Only '.($v->user?->name ?? 'the rep').' can check in to this visit.');
        }
        if ($v->status !== 'planned') {
            $this->fail('visit', $v->status === 'in_progress' ? 'You are already checked in.' : 'This visit is '.strtolower(Visit::STATUSES[$v->status] ?? $v->status).'.');
        }
        if ($v->planned_at->gt(now()->endOfDay())) {
            $this->fail('visit', 'This visit is planned for '.$v->planned_at->format('D j M').'. Move it to today to check in now.');
        }
        $field = \App\Services\Field\Field::ready();
        if ($field) {
            \App\Services\Field\Field::requireConsent($by);
        }
        [$lat, $lng, $acc] = \App\Services\Field\Field::point($lat, $lng, $accuracy);
        $open = Visit::query()->where('user_id', $by->id)->where('status', 'in_progress')->whereKeyNot($v->id)->with(['customer', 'lead', 'application'])->first();
        if ($open) {
            $this->fail('visit', 'Check out of your visit to '.$open->placeName().' first.');
        }

        return DB::transaction(function () use ($v, $lat, $lng, $acc, $saveAsCustomerLocation, $by, $field) {
            // Checking in to a visit starts the working day too, with the same reading.
            $shift = $field ? app(\App\Services\Field\AttendanceService::class)->ensureOnDuty($by, $lat, $lng, $acc) : null;
            $target = $v->target();
            $distance = null;
            $offSite = false;
            if ($target) {
                $distance = self::distance($lat, $lng, $target[0], $target[1]);
                // Allow for the phone's own uncertainty (capped) on top of the radius.
                $offSite = $distance > self::radius() + min($acc ?? 0, 150);
            } elseif ($saveAsCustomerLocation) {
                if ($acc === null || $acc > 100) {
                    $this->fail('location', 'Your location isn\'t precise enough to save as the address (±'.($acc ?? '?').' m). Try again outside, or check in without saving it.');
                }
                $kind = $v->kind ?? 'customer';
                if ($kind === 'customer' && $v->customer) {
                    $v->customer->forceFill(['lat' => $lat, 'lng' => $lng])->save();
                    $this->activities->log('customer', $v->customer->id, 'system', 'Location saved from '.$by->name.'\'s visit check-in', null, $by);
                } elseif (in_array($kind, ['lead', 'provider'], true) && $v->lead) {
                    $v->lead->forceFill(['lat' => $lat, 'lng' => $lng])->save();
                    $this->activities->log('lead', $v->lead->id, 'system', 'Location saved from '.$by->name.'\'s visit check-in', null, $by);
                } elseif ($kind === 'outreach') {
                    $v->forceFill(['venue_lat' => $lat, 'venue_lng' => $lng]);
                }
            }
            $v->forceFill(['status' => 'in_progress', 'checked_in_at' => now(), 'check_in_lat' => $lat, 'check_in_lng' => $lng,
                'check_in_accuracy' => $acc, 'check_in_distance' => $distance, 'off_site' => $offSite] + ($shift ? ['shift_id' => $shift->id] : []))->save();

            return $v->fresh(['customer', 'lead', 'application']);
        });
    }

    /** Finish the visit: outcome and notes go on the timeline; optional next step and follow-up reminder. */
    public function checkOut(Visit $v, array $d, User $by): Visit
    {
        if ($v->user_id !== $by->id) {
            $this->fail('outcome', 'Only '.($v->user?->name ?? 'the rep').' can check out of this visit.');
        }
        if ($v->status !== 'in_progress') {
            $this->fail('outcome', 'Check in first.');
        }
        $outcome = $d['outcome'] ?? null;
        if (! array_key_exists((string) $outcome, Visit::OUTCOMES)) {
            $this->fail('outcome', 'How did the visit go?');
        }
        $notes = trim((string) ($d['notes'] ?? ''));
        $next = mb_substr(trim((string) ($d['next_step'] ?? '')), 0, 255) ?: null;
        $lat = isset($d['lat']) && is_numeric($d['lat']) && abs((float) $d['lat']) <= 90 ? round((float) $d['lat'], 7) : null;
        $lng = isset($d['lng']) && is_numeric($d['lng']) && abs((float) $d['lng']) <= 180 ? round((float) $d['lng'], 7) : null;

        return DB::transaction(function () use ($v, $d, $by, $outcome, $notes, $next, $lat, $lng) {
            $v->forceFill(['status' => 'completed', 'checked_out_at' => now(), 'check_out_lat' => $lat, 'check_out_lng' => $lng,
                'outcome' => $outcome, 'notes' => $notes ?: null, 'next_step' => $next])->save();
            $mins = $v->minutesOnSite();
            $body = collect([
                $notes ?: null,
                $next ? 'Next step: '.$next : null,
                'On site '.($mins !== null ? $mins.' min' : '—').($v->off_site ? ' · checked in '.number_format((int) $v->check_in_distance).' m from the saved address' : ''),
            ])->filter()->implode("\n");
            $summary = 'Visit: '.$v->purpose.' · '.Visit::OUTCOMES[$outcome];
            [$type, $id] = match (true) {
                (bool) $v->opportunity_id => ['opportunity', $v->opportunity_id],
                (bool) $v->contact_id => ['customer', $v->contact_id],
                (bool) $v->lead_id => ['lead', $v->lead_id],
                default => [null, null], // outreach: the visit record itself is the log
            };
            if (! $type) {
                if (! empty($d['follow_up_at'])) {
                    $this->fail('follow_up_at', 'Reminders are for visits to a customer or a lead.');
                }

                return $v->fresh(['customer', 'opportunity']);
            }
            $a = $this->activities->log($type, $id, 'visit', $summary, $body, $by, null, $v->checked_in_at?->toDateTimeString());
            if ($type === 'opportunity') {
                // Also on the customer's own timeline.
                $this->activities->log('customer', $v->contact_id, 'visit', $summary, $body, $by, null, $v->checked_in_at?->toDateTimeString());
                if ($next) {
                    Opportunity::query()->whereKey($v->opportunity_id)->where('status', 'open')->update(['next_step' => $next]);
                }
            }
            $v->forceFill(['activity_id' => $a->id])->save();
            if (! empty($d['follow_up_at'])) {
                $this->activities->remind($type, $id, ['remind_at' => $d['follow_up_at'], 'note' => $next ?: 'Follow up on the visit to '.$v->placeName(), 'user_id' => $by->id], $by);
            }

            return $v->fresh(['customer', 'opportunity']);
        });
    }

    public function cancel(Visit $v, ?string $reason, User $by): Visit
    {
        if ($v->user_id !== $by->id && ! self::manages($by)) {
            $this->fail('reason', 'Only the person visiting or a manager can cancel this visit.');
        }
        if ($v->status !== 'planned') {
            $this->fail('reason', 'Only a planned visit can be cancelled.');
        }
        $v->forceFill(['status' => 'cancelled', 'cancel_reason' => $reason ? mb_substr(trim($reason), 0, 255) : null])->save();

        return $v;
    }
}
