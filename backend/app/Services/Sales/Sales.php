<?php

namespace App\Services\Sales;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\AccountingSetting;
use App\Models\User;
use App\Services\Crm\Crm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/** Sales suite access and shared lists. Rep = own deals; manager = all deals + approvals; admin (setup) = stages, price books, any approval. */
class Sales
{
    public const GROUP = 'Sales';

    public const SETUP_GROUP = 'Sales setup';

    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Crm::ready() && Schema::hasTable('sales_opportunities');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }

    public static function can(string $level = 'view', ?User $u = null): bool
    {
        if (! self::ready()) {
            return false;
        }
        if ($u && $u->id !== Auth::id()) {
            return $u->status === 'active' && ! in_array($u->role, Crm::NO_CRM_ROLES, true) && match ($level) {
                'setup' => $u->hasPermission('sales.setup'),
                'manage' => $u->hasPermission('sales.manage') || $u->hasPermission('sales.setup'),
                default => $u->hasPermission('sales.view') || $u->hasPermission('sales.manage') || $u->hasPermission('sales.setup'),
            };
        }

        return match ($level) {
            'setup' => Acc::can('sales_setup'),
            'manage' => Acc::can('sales_manage'),
            default => Acc::can('sales'),
        };
    }

    /** Opportunities the user may see: managers see all, reps their own. */
    public static function visible(Builder $q, ?User $u = null): Builder
    {
        $u ??= Auth::user();
        if (! $u) {
            return $q->whereRaw('1 = 0');
        }

        return self::can('manage', $u) ? $q : $q->where('owner_id', $u->id);
    }

    public static function mayEdit(\App\Models\Sales\Opportunity $o, ?User $u = null): bool
    {
        $u ??= Auth::user();

        return $u && (self::can('manage', $u) || ($o->owner_id === $u->id && self::can('view', $u)));
    }

    /** Everyone who can own deals. */
    public static function reps(): Collection
    {
        return User::query()->where('status', 'active')->whereNotIn('role', Crm::NO_CRM_ROLES)->orderBy('name')->get()
            ->filter(fn (User $u) => self::can('view', $u))->values();
    }

    public static function repOptions(): array
    {
        return self::reps()->pluck('name', 'id')->all();
    }

    public static function managers(): Collection
    {
        return self::reps()->filter(fn (User $u) => self::can('manage', $u))->values();
    }

    public static function admins(): Collection
    {
        return self::reps()->filter(fn (User $u) => self::can('setup', $u))->values();
    }

    public static function settings(): AccountingSetting
    {
        return AccountingSetting::current();
    }

    public static function repLimit(): float
    {
        return (float) (self::settings()->sales_rep_max_discount ?? 10);
    }

    public static function managerLimit(): float
    {
        return max(self::repLimit(), (float) (self::settings()->sales_manager_max_discount ?? 25));
    }
}
