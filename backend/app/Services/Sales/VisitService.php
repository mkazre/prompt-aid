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
 * Field visits: a rep plans a visit, checks in on site (the phone's GPS is compared with the customer's saved
 * location) and checks out with the outcome, which goes on the customer's or deal's timeline.
 */
class VisitService
{
    public function __construct(private ActivityService $activities) {}

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    /** Visits the user may see: managers see everyone's, reps their own. */
    public static function visible(Builder $q, ?User $u = null): Builder
    {
        $u ??= Auth::user();
        if (! $u) {
            return $q->whereRaw('1 = 0');
        }

        return Sales::can('manage', $u) ? $q : $q->where('user_id', $u->id);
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
        if (! Sales::can('view', $by)) {
            $this->fail('contact_id', 'Only the sales team plans visits.');
        }
        if ($v->exists && $v->status !== 'planned') {
            $this->fail('planned_at', 'Only a planned visit can be changed.');
        }
        if ($v->exists && $v->user_id !== $by->id && ! Sales::can('manage', $by)) {
            $this->fail('planned_at', 'Only the rep or a sales manager can change this visit.');
        }
        $manager = Sales::can('manage', $by);
        $userId = (int) ($d['user_id'] ?? $v->user_id ?? $by->id);
        if (! $manager && $userId !== $by->id) {
            $this->fail('user_id', 'Only a sales manager can plan visits for someone else.');
        }
        $rep = User::query()->find($userId);
        if (! $rep || ! Sales::can('view', $rep)) {
            $this->fail('user_id', 'The visit must be done by someone on the sales team.');
        }
        $customer = Contact::query()->find($d['contact_id'] ?? $v->contact_id);
        if (! $customer || ! in_array($customer->type, ['customer', 'both'], true)) {
            $this->fail('contact_id', 'Choose the customer to visit.');
        }
        $oppId = ! empty($d['opportunity_id']) ? (int) $d['opportunity_id'] : null;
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
        $v->fill(['user_id' => $userId, 'contact_id' => $customer->id, 'opportunity_id' => $oppId, 'purpose' => mb_substr($purpose, 0, 160), 'planned_at' => $at]);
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
        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180 || ((float) $lat == 0.0 && (float) $lng == 0.0)) {
            $this->fail('location', 'We couldn\'t read your location. Allow location for this site and try again.');
        }
        $open = Visit::query()->where('user_id', $by->id)->where('status', 'in_progress')->whereKeyNot($v->id)->with('customer')->first();
        if ($open) {
            $this->fail('visit', 'Check out of your visit to '.($open->customer?->name ?? 'another customer').' first.');
        }
        $lat = round((float) $lat, 7);
        $lng = round((float) $lng, 7);
        $acc = is_numeric($accuracy) ? (int) min(max(round((float) $accuracy), 0), 100000) : null;

        return DB::transaction(function () use ($v, $lat, $lng, $acc, $saveAsCustomerLocation, $by) {
            $c = $v->customer;
            $distance = null;
            $offSite = false;
            if ($c && $c->hasLocation()) {
                $distance = self::distance($lat, $lng, (float) $c->lat, (float) $c->lng);
                // Allow for the phone's own uncertainty (capped) on top of the radius.
                $offSite = $distance > self::radius() + min($acc ?? 0, 150);
            } elseif ($c && $saveAsCustomerLocation) {
                if ($acc === null || $acc > 100) {
                    $this->fail('location', 'Your location isn\'t precise enough to save as the customer\'s address (±'.($acc ?? '?').' m). Try again outside, or check in without saving it.');
                }
                $c->forceFill(['lat' => $lat, 'lng' => $lng])->save();
                $this->activities->log('customer', $c->id, 'system', 'Location saved from '.$by->name.'\'s visit check-in', null, $by);
            }
            $v->forceFill(['status' => 'in_progress', 'checked_in_at' => now(), 'check_in_lat' => $lat, 'check_in_lng' => $lng,
                'check_in_accuracy' => $acc, 'check_in_distance' => $distance, 'off_site' => $offSite])->save();

            return $v->fresh(['customer']);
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
                'On site '.($mins !== null ? $mins.' min' : '—').($v->off_site ? ' · checked in '.number_format((int) $v->check_in_distance).' m from the customer\'s address' : ''),
            ])->filter()->implode("\n");
            $summary = 'Visit: '.$v->purpose.' · '.Visit::OUTCOMES[$outcome];
            $type = $v->opportunity_id ? 'opportunity' : 'customer';
            $id = $v->opportunity_id ?: $v->contact_id;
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
                $this->activities->remind($type, $id, ['remind_at' => $d['follow_up_at'], 'note' => $next ?: 'Follow up on the visit to '.$v->customer?->name, 'user_id' => $by->id], $by);
            }

            return $v->fresh(['customer', 'opportunity']);
        });
    }

    public function cancel(Visit $v, ?string $reason, User $by): Visit
    {
        if ($v->user_id !== $by->id && ! Sales::can('manage', $by)) {
            $this->fail('reason', 'Only the rep or a sales manager can cancel this visit.');
        }
        if ($v->status !== 'planned') {
            $this->fail('reason', 'Only a planned visit can be cancelled.');
        }
        $v->forceFill(['status' => 'cancelled', 'cancel_reason' => $reason ? mb_substr(trim($reason), 0, 255) : null])->save();

        return $v;
    }
}
