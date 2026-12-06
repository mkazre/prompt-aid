<?php

namespace App\Services\Sales;

use App\Models\Accounting\Contact;
use App\Models\Sales\Territory;
use App\Models\User;
use App\Services\Crm\Crm;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Territories: which provinces and reps each covers, and which territory a customer falls in. */
class TerritoryService
{
    public function save(Territory $t, array $d, ?User $by): Territory
    {
        if ($by && ! Sales::can('setup', $by)) {
            throw ValidationException::withMessages(['name' => 'Only a sales admin can set up territories.']);
        }
        $name = trim((string) ($d['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Name the territory, e.g. "Gauteng North".']);
        }
        if (Territory::query()->where('name', $name)->whereKeyNot($t->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'There is already a territory called '.$name.'.']);
        }
        $provinces = array_values(array_intersect(array_keys(Crm::PROVINCES), (array) ($d['provinces'] ?? [])));
        $managerId = ! empty($d['manager_id']) ? (int) $d['manager_id'] : null;
        if ($managerId && ! Sales::can('manage', User::query()->find($managerId))) {
            throw ValidationException::withMessages(['manager_id' => 'The territory manager must be a sales manager.']);
        }
        $members = collect((array) ($d['members'] ?? []))->map(fn ($id) => (int) $id)->unique()->values();
        $bad = $members->first(fn ($id) => ! ($u = User::query()->find($id)) || ! Sales::can('view', $u));
        if ($bad) {
            throw ValidationException::withMessages(['members' => 'Everyone in a territory must be on the sales team.']);
        }

        return DB::transaction(function () use ($t, $d, $name, $provinces, $managerId, $members) {
            $t->fill(['name' => mb_substr($name, 0, 80), 'provinces' => $provinces ?: null, 'manager_id' => $managerId,
                'description' => $d['description'] ?? null, 'color' => $d['color'] ?? ($t->color ?: '#2563eb'), 'is_active' => (bool) ($d['is_active'] ?? true)])->save();
            $t->members()->sync($members->all());

            return $t->fresh();
        });
    }

    /** The territory a customer belongs to: chosen on the customer, otherwise by province. */
    public function territoryIdFor(?Contact $c): ?int
    {
        if (! $c) {
            return null;
        }

        return $c->territory_id ?: Territory::forProvince($c->province)?->id;
    }

    /** Put customers with no territory into the one covering their province. Returns how many moved. */
    public function assignByProvince(): int
    {
        $n = 0;
        foreach (Territory::query()->where('is_active', true)->orderBy('name')->get() as $t) {
            if (! $t->provinces) {
                continue;
            }
            $n += Contact::query()->whereNull('territory_id')->whereIn('type', ['customer', 'both'])->whereIn('province', $t->provinces)->update(['territory_id' => $t->id]);
        }
        // Open deals follow their customer.
        DB::table('sales_opportunities')->where('status', 'open')->whereNull('territory_id')->orderBy('id')->get(['id', 'contact_id'])
            ->each(function ($o) {
                $tid = Contact::query()->whereKey($o->contact_id)->value('territory_id');
                if ($tid) {
                    DB::table('sales_opportunities')->where('id', $o->id)->update(['territory_id' => $tid]);
                }
            });

        return $n;
    }

    /** Rep ids working a territory (members plus its manager). */
    public function userIds(int $territoryId): array
    {
        $t = Territory::query()->find($territoryId);

        return $t ? $t->members()->pluck('users.id')->push($t->manager_id)->filter()->unique()->values()->all() : [];
    }
}
