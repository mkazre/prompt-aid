<?php

namespace App\Services\Sales;

use App\Models\Sales\Target;
use App\Models\Sales\Territory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Monthly targets for reps and for the whole team. */
class TargetService
{
    public static function monthStart(mixed $month): Carbon
    {
        try {
            $m = $month instanceof \DateTimeInterface ? Carbon::instance($month) : Carbon::parse(strlen((string) $month) === 7 ? $month.'-01' : (string) $month);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['month' => 'Choose the month.']);
        }

        return $m->copy()->startOfMonth()->startOfDay();
    }

    public function set(array $d, ?User $by, ?Target $t = null): Target
    {
        if ($by && ! Sales::can('manage', $by)) {
            throw ValidationException::withMessages(['amount' => 'Only a sales manager can set targets.']);
        }
        if (empty($d['month'])) {
            throw ValidationException::withMessages(['month' => 'Choose the month.']);
        }
        $month = self::monthStart($d['month']);
        $userId = ! empty($d['user_id']) ? (int) $d['user_id'] : null;
        if ($userId && ! Sales::can('view', User::query()->find($userId))) {
            throw ValidationException::withMessages(['user_id' => 'Targets are for people on the sales team.']);
        }
        $territoryId = ! empty($d['territory_id']) ? (int) $d['territory_id'] : null;
        if ($territoryId && ! Territory::query()->whereKey($territoryId)->exists()) {
            throw ValidationException::withMessages(['territory_id' => 'Choose a territory.']);
        }
        $amount = round((float) ($d['amount'] ?? 0), 2);
        if ($amount < 0) {
            throw ValidationException::withMessages(['amount' => 'A target can\'t be negative.']);
        }
        $int = fn ($v) => $v === null || $v === '' ? null : max(0, (int) $v);
        $dupe = Target::query()->whereDate('month', $month->toDateString())
            ->where(fn ($q) => $userId ? $q->where('user_id', $userId) : $q->whereNull('user_id'))
            ->where(fn ($q) => $territoryId ? $q->where('territory_id', $territoryId) : $q->whereNull('territory_id'))
            ->when($t?->exists, fn ($q) => $q->whereKeyNot($t->id))->first();
        if ($t?->exists) {
            if ($dupe) {
                throw ValidationException::withMessages(['month' => 'There is already a target for '.$month->format('F Y').' for '.($userId ? 'this person' : 'the whole team').'.']);
            }
        } else {
            $t = $dupe ?? new Target; // setting a month that already has a target updates it
        }
        $t->fill(['user_id' => $userId, 'territory_id' => $territoryId, 'month' => $month->toDateString(), 'amount' => $amount,
            'deals' => $int($d['deals'] ?? null), 'visits' => $int($d['visits'] ?? null)]);
        $t->created_by ??= $by?->id;
        $t->save();

        return $t->fresh(['user', 'territory']);
    }

    /** The same target for every month of a year. Returns how many months were set. */
    public function setYear(array $d, int $year, ?User $by): int
    {
        if ($year < 2020 || $year > 2100) {
            throw ValidationException::withMessages(['year' => 'Choose the year.']);
        }

        return DB::transaction(function () use ($d, $year, $by) {
            for ($m = 1; $m <= 12; $m++) {
                $this->set(['month' => sprintf('%04d-%02d-01', $year, $m)] + $d, $by);
            }

            return 12;
        });
    }

    /**
     * Target for a set of months. A rep: their own rows. The team (null): the team row for a month if there is one,
     * otherwise the sum of the reps' rows. With a territory: only rows for that territory.
     *
     * @param  list<Carbon>  $months
     * @return array{amount: float, deals: int|null, visits: int|null}
     */
    public function for(?int $userId, array $months, ?int $territoryId = null): array
    {
        $out = ['amount' => 0.0, 'deals' => null, 'visits' => null];
        foreach ($months as $m) {
            $rows = Target::query()->whereDate('month', $m->toDateString())
                ->when($territoryId, fn ($q) => $q->where('territory_id', $territoryId), fn ($q) => $q->whereNull('territory_id'))->get();
            if ($userId) {
                $rows = $rows->where('user_id', $userId);
            } else {
                $team = $rows->whereNull('user_id');
                $rows = $team->isNotEmpty() ? $team : $rows->whereNotNull('user_id');
            }
            $out['amount'] += (float) $rows->sum('amount');
            foreach (['deals', 'visits'] as $k) {
                $set = $rows->whereNotNull($k);
                if ($set->isNotEmpty()) {
                    $out[$k] = ($out[$k] ?? 0) + (int) $set->sum($k);
                }
            }
        }
        $out['amount'] = round($out['amount'], 2);

        return $out;
    }
}
