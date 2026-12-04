<?php

namespace App\Filament\Resources\Accounting\Support;

use App\Providers\AccountingServiceProvider;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Accounting access + small helpers shared by every Accounting screen in /staff.
 *  view   = see the books;  post = capture & approve;  manage = settings, chart, lock date, reconciliations;
 *  payroll = employees & payroll (salary data).
 */
class Acc
{
    public const GROUP = 'Accounting';

    public static function can(string $level = 'view'): bool
    {
        $u = Auth::user();
        if (! $u || $u->status !== 'active' || ! AccountingServiceProvider::ready()) {
            return false;
        }
        // Practice / provider roles never see Prompt Aid's own books, whatever a role grants.
        if (in_array($u->role, [\App\Models\User::ROLE_DOCTOR, \App\Models\User::ROLE_CLINIC_ADMIN, \App\Models\User::ROLE_PRACTICE_RECEPTION,
            \App\Models\User::ROLE_PATIENT, \App\Models\User::ROLE_DRIVER, \App\Models\User::ROLE_PHARMACY_ADMIN, \App\Models\User::ROLE_THIRD_PARTY], true)) {
            return false;
        }

        return match ($level) {
            'payroll' => $u->hasPermission('payroll.manage'),
            'manage' => $u->hasPermission('accounting.manage'),
            'post' => $u->hasPermission('accounting.post') || $u->hasPermission('accounting.manage'),
            default => $u->hasPermission('accounting.view') || $u->hasPermission('accounting.post') || $u->hasPermission('accounting.manage'),
        };
    }

    public static function money(float|int|string|null $v): string
    {
        $v = (float) $v;

        return ($v < 0 ? '-R ' : 'R ').number_format(abs($v), 2, '.', ' ');
    }

    /** Run a service call; turn validation / runtime errors into a red notification instead of a crash. */
    public static function attempt(callable $fn, ?string $success = null): mixed
    {
        try {
            $r = $fn();
            if ($success) {
                Notification::make()->title($success)->success()->send();
            }

            return $r;
        } catch (ValidationException $e) {
            Notification::make()->title('Not saved')->body(collect($e->errors())->flatten()->first() ?? $e->getMessage())->danger()->persistent()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title('Not saved')->body($e->getMessage())->danger()->persistent()->send();
        }

        return null;
    }

    /** Like attempt(), but rethrows as a Halt so a modal stays open with the user's input. */
    public static function orHalt(callable $fn, ?string $success = null): mixed
    {
        try {
            $r = $fn();
            if ($success) {
                Notification::make()->title($success)->success()->send();
            }

            return $r;
        } catch (ValidationException $e) {
            Notification::make()->title('Not saved')->body(collect($e->errors())->flatten()->first() ?? $e->getMessage())->danger()->persistent()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title('Not saved')->body($e->getMessage())->danger()->persistent()->send();
        }
        throw new \Filament\Support\Exceptions\Halt;
    }
}
