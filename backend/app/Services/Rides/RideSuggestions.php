<?php

namespace App\Services\Rides;

use App\Models\Appointment;
use App\Models\Order;
use App\Models\Ride;
use App\Models\SavedPlace;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * "Where to?" suggestions for the shuttle booking screen (app + website),
 * built only from the patient's own data, in this order:
 *   1. next upcoming appointment's practice (links the trip to the appointment);
 *   2. saved places (Home, Work, custom);
 *   3. practices from past appointments;
 *   4. the pharmacy of the latest order;
 *   5. recent pickups / drop-offs (de-duplicated, newest first).
 * Every item has lat/lng so the fare can be priced immediately.
 */
class RideSuggestions
{
    public const MAX_RECENTS = 6;

    /** @return array<int, array<string, mixed>> */
    public function for(User $user): array
    {
        $out = [];
        $seen = [];
        /** Adds an item; false when skipped (no coordinates, or a recent at an already-listed spot). */
        $add = function (array $item) use (&$out, &$seen): bool {
            if (! isset($item['lat'], $item['lng']) || ! is_numeric($item['lat']) || ! is_numeric($item['lng'])) {
                return false;
            }
            $key = round((float) $item['lat'], 4).','.round((float) $item['lng'], 4);
            // First one at a spot wins (appointment → saved → practice → pharmacy → recent);
            // the patient's own saved places always show, even at an already-listed spot.
            if (isset($seen[$key]) && ($item['type'] ?? '') !== 'saved') {
                return false;
            }
            $seen[$key] = true;
            $item['lat'] = (float) $item['lat'];
            $item['lng'] = (float) $item['lng'];
            $out[] = $item;

            return true;
        };

        $patient = $user->patientProfile;

        // 1. Next appointment at a practice with a map pin.
        if ($patient) {
            $next = Appointment::query()
                ->with(['clinic', 'doctor.user'])
                ->where('patient_profile_id', $patient->id)
                ->whereIn('status', [Appointment::STATUS_CONFIRMED, Appointment::STATUS_PENDING])
                ->whereDate('date', '>=', now(Appointment::CLINIC_TIMEZONE)->toDateString())
                ->whereHas('clinic', fn ($q) => $q->whereNotNull('lat')->whereNotNull('lng'))
                ->orderBy('date')->orderBy('start_time')
                ->limit(5)->get()
                ->first(fn (Appointment $a) => ! $a->isVideo() && Carbon::parse($a->date->toDateString().' '.substr((string) $a->start_time, 0, 5), Appointment::CLINIC_TIMEZONE)->isFuture());
            if ($next) {
                $when = Carbon::parse($next->date->toDateString().' '.substr((string) $next->start_time, 0, 5), Appointment::CLINIC_TIMEZONE);
                $add([
                    'id' => 'appt-'.$next->id,
                    'type' => 'appointment',
                    'icon' => 'calendar',
                    'label' => $next->clinic->name,
                    'sub' => trim(($next->doctor?->user?->name ? 'Dr. '.preg_replace('/^Dr\.?\s*/i', '', $next->doctor->user->name).' · ' : '').$when->format('D j M, H:i')),
                    'address' => $next->clinic->shuttleAddress(),
                    'lat' => $next->clinic->lat,
                    'lng' => $next->clinic->lng,
                    'appointment_id' => $next->id,
                    'arrive_by' => $when->toIso8601String(),
                ]);
            }
        }

        // 2. Saved places: Home, Work, then custom.
        SavedPlace::query()->where('user_id', $user->id)
            ->orderByRaw("CASE kind WHEN 'home' THEN 0 WHEN 'work' THEN 1 ELSE 2 END")->orderBy('label')
            ->get()
            ->each(fn (SavedPlace $p) => $add(['id' => 'place-'.$p->id, 'type' => 'saved', 'place_id' => $p->id, 'kind' => $p->kind, 'sub' => $p->address] + $p->toApi()));

        if (! $patient) {
            return $out;
        }

        // 3. Practices from past appointments.
        Appointment::query()->with('clinic')
            ->where('patient_profile_id', $patient->id)
            ->whereNotNull('clinic_id')
            ->whereHas('clinic', fn ($q) => $q->whereNotNull('lat')->whereNotNull('lng'))
            ->latest('date')->limit(30)->get()
            ->unique('clinic_id')->take(3)
            ->each(fn (Appointment $a) => $add([
                'id' => 'clinic-'.$a->clinic_id,
                'type' => 'clinic',
                'icon' => 'plus-square',
                'label' => $a->clinic->name,
                'sub' => 'Your practice',
                'address' => $a->clinic->shuttleAddress(),
                'lat' => $a->clinic->lat,
                'lng' => $a->clinic->lng,
            ]));

        // 4. Pharmacy of the latest order.
        $order = Order::query()->with('pharmacy')
            ->where('patient_profile_id', $patient->id)
            ->whereHas('pharmacy', fn ($q) => $q->whereNotNull('lat')->whereNotNull('lng'))
            ->latest('id')->first();
        if ($order?->pharmacy) {
            $ph = $order->pharmacy;
            $add([
                'id' => 'pharmacy-'.$ph->id,
                'type' => 'pharmacy',
                'icon' => 'shopping-bag',
                'label' => $ph->name,
                'sub' => 'Your pharmacy',
                'address' => trim(($ph->address ?? '').($ph->city ? ', '.$ph->city : ''), ', ') ?: $ph->name,
                'lat' => $ph->lat,
                'lng' => $ph->lng,
            ]);
        }

        // 5. Recent places from the patient's own trips.
        $recents = 0;
        $rides = Ride::query()->where('patient_profile_id', $patient->id)
            ->latest('id')->limit(40)
            ->get(['id', 'pickup_address', 'pickup_lat', 'pickup_lng', 'dropoff_address', 'dropoff_lat', 'dropoff_lng']);
        foreach ($rides as $r) {
            foreach (['dropoff', 'pickup'] as $end) {
                if ($recents >= self::MAX_RECENTS) {
                    break 2;
                }
                $addr = trim((string) $r->{$end.'_address'});
                if ($addr === '' || $r->{$end.'_lat'} === null) {
                    continue;
                }
                $kept = $add([
                    'id' => 'recent-'.$r->id.'-'.$end,
                    'type' => 'recent',
                    'icon' => 'clock',
                    'label' => self::shortLabel($addr),
                    'sub' => $addr,
                    'address' => $addr,
                    'lat' => $r->{$end.'_lat'},
                    'lng' => $r->{$end.'_lng'},
                ]);
                if ($kept) {
                    $recents++;
                }
            }
        }

        return $out;
    }

    /** "12 Main Road, Rosebank, Johannesburg, 2196" → "12 Main Road, Rosebank". */
    public static function shortLabel(string $address): string
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $address))));

        return mb_substr(implode(', ', array_slice($parts, 0, 2)) ?: $address, 0, 80);
    }
}
