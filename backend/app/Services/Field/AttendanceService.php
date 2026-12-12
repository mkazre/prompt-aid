<?php

namespace App\Services\Field;

use App\Models\Field\Shift;
use App\Models\Sales\Visit;
use App\Models\User;
use App\Services\Crm\Crm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Daily shift check-in / check-out with one GPS reading each, and the attendance register built from them. */
class AttendanceService
{
    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    /** Today's shift, whatever its state. */
    public static function today(User $u): ?Shift
    {
        return Shift::query()->where('user_id', $u->id)->whereDate('work_date', now()->toDateString())->first();
    }

    public static function onDuty(User $u): ?Shift
    {
        $s = self::today($u);

        return $s && $s->status === 'on_duty' ? $s : null;
    }

    /** Start the working day (or carry on with it after ending it by mistake). */
    public function start(User $u, mixed $lat, mixed $lng, mixed $accuracy, ?string $plan = null): Shift
    {
        if (! Field::can($u)) {
            $this->fail('shift', 'Only field staff check in for the day.');
        }
        Field::requireConsent($u);
        [$lat, $lng, $acc] = Field::point($lat, $lng, $accuracy);
        $this->closeStale($u);
        $plan = trim((string) $plan) !== '' ? mb_substr(trim((string) $plan), 0, 2000) : null;

        return DB::transaction(function () use ($u, $lat, $lng, $acc, $plan) {
            $s = Shift::query()->where('user_id', $u->id)->whereDate('work_date', now()->toDateString())->lockForUpdate()->first();
            if ($s && $s->status === 'on_duty') {
                $this->fail('shift', 'You are already on duty since '.$s->started_at->format('H:i').'.');
            }
            if ($s) {
                // Ended earlier today: back on duty; the first start time stays, the end is cleared.
                $s->forceFill(['status' => 'on_duty', 'ended_at' => null, 'end_lat' => null, 'end_lng' => null, 'end_accuracy' => null,
                    'end_note' => trim(($s->end_note ? $s->end_note."\n" : '').'Back on duty at '.now()->format('H:i'))])->save();

                return $s;
            }

            return Shift::query()->create(['user_id' => $u->id, 'work_date' => now()->toDateString(), 'status' => 'on_duty', 'started_at' => now(),
                'start_lat' => $lat, 'start_lng' => $lng, 'start_accuracy' => $acc, 'plan' => $plan]);
        });
    }

    /** A visit check-in counts as starting the day when the officer forgot to. */
    public function ensureOnDuty(User $u, float $lat, float $lng, ?int $acc): Shift
    {
        return self::onDuty($u) ?? $this->start($u, $lat, $lng, $acc);
    }

    public function end(User $u, mixed $lat, mixed $lng, mixed $accuracy, ?string $note = null): Shift
    {
        $s = self::onDuty($u);
        if (! $s) {
            $this->fail('shift', 'You are not on duty.');
        }
        [$lat, $lng, $acc] = Field::point($lat, $lng, $accuracy);
        $open = Visit::query()->where('user_id', $u->id)->where('status', 'in_progress')->first();
        if ($open) {
            $this->fail('shift', 'Check out of your visit to '.$open->placeName().' first.');
        }
        $note = trim((string) $note);
        $s->forceFill(['status' => 'ended', 'ended_at' => now(), 'end_lat' => $lat, 'end_lng' => $lng, 'end_accuracy' => $acc,
            'end_note' => trim(($s->end_note ? $s->end_note."\n" : '').$note) ?: null])->save();

        return $s;
    }

    /**
     * Shifts from earlier days still "on duty" become "not checked out" (nobody's location is read for them).
     * With $u, only that person's; otherwise everyone's (daily tick). Returns how many.
     */
    public function closeStale(?User $u = null): int
    {
        $stale = Shift::query()->where('status', 'on_duty')->whereDate('work_date', '<', now()->toDateString())
            ->when($u, fn ($q) => $q->where('user_id', $u->id))->with('user')->get();
        foreach ($stale as $s) {
            $s->forceFill(['status' => 'not_closed'])->save();
            if (! $u && $s->user) {
                Crm::notify($s->user, 'You did not end your day on '.$s->work_date->format('D j M'), 'Tap "End my day" before you finish, so your attendance is complete.', null, 'warning', 'heroicon-o-clock');
            }
        }

        return $stale->count();
    }

    /** POPIA retention: remove exact coordinates older than the retention period; keep the times and on-site flags. */
    public function purgeLocations(): int
    {
        $cut = now()->subDays(Field::retentionDays());
        $n = Shift::query()->whereNull('location_purged_at')->whereDate('work_date', '<', $cut->toDateString())
            ->update(['start_lat' => null, 'start_lng' => null, 'start_accuracy' => null, 'end_lat' => null, 'end_lng' => null, 'end_accuracy' => null, 'location_purged_at' => now()]);
        $n += Visit::query()->whereNull('location_purged_at')->where('planned_at', '<', $cut)->where(fn ($q) => $q->whereNotNull('check_in_lat')->orWhereNotNull('check_out_lat'))
            ->update(['check_in_lat' => null, 'check_in_lng' => null, 'check_in_accuracy' => null, 'check_out_lat' => null, 'check_out_lng' => null, 'location_purged_at' => now()]);

        return $n;
    }

    /**
     * The register for a period: one row per officer per day they worked or were expected.
     *
     * @return Collection<int, array{shift: Shift, visits: int, off_site: int, minutes: ?int, km: ?float}>
     */
    public function register(Carbon $from, Carbon $to, ?int $userId = null): Collection
    {
        $shifts = Shift::query()->with('user')->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->when($userId, fn ($q) => $q->where('user_id', $userId))->orderByDesc('work_date')->orderBy('started_at')->get();
        $visits = Visit::query()->whereIn('user_id', $shifts->pluck('user_id')->unique())->whereNotNull('checked_in_at')
            ->whereBetween('checked_in_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->orderBy('checked_in_at')->get()
            ->groupBy(fn (Visit $v) => $v->user_id.'|'.$v->checked_in_at->toDateString());

        return $shifts->map(function (Shift $s) use ($visits) {
            $day = $visits->get($s->user_id.'|'.$s->work_date->toDateString(), collect());

            return ['shift' => $s, 'visits' => $day->count(), 'off_site' => $day->where('off_site', true)->count(), 'minutes' => $s->minutes(),
                'km' => self::trailKm($s, $day)];
        });
    }

    /**
     * Straight-line km along the day's GPS readings (start → each visit → end). A floor for the distance travelled:
     * roads are longer, but a claim far above several times this needs a question.
     */
    public static function trailKm(Shift $s, Collection $visits): ?float
    {
        $pts = collect();
        if ($s->start_lat !== null) {
            $pts->push([$s->start_lat, $s->start_lng]);
        }
        foreach ($visits->sortBy('checked_in_at') as $v) {
            if ($v->check_in_lat !== null) {
                $pts->push([$v->check_in_lat, $v->check_in_lng]);
            }
        }
        if ($s->end_lat !== null) {
            $pts->push([$s->end_lat, $s->end_lng]);
        }
        if ($pts->count() < 2) {
            return null;
        }
        $m = 0;
        for ($i = 1; $i < $pts->count(); $i++) {
            $m += \App\Services\Sales\VisitService::distance((float) $pts[$i - 1][0], (float) $pts[$i - 1][1], (float) $pts[$i][0], (float) $pts[$i][1]);
        }

        return round($m / 1000, 1);
    }
}
