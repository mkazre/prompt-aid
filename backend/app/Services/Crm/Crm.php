<?php

namespace App\Services\Crm;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\User;
use App\Services\Hr\EssAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Shared CRM lists, access checks and staff notifications. */
class Crm
{
    public const GROUP = 'CRM';

    public const SETUP_GROUP = 'CRM setup';

    /** The kinds of business Prompt Aid sells to or partners with (never patients). */
    public const SEGMENTS = [
        'practice' => 'GP / specialist practice', 'clinic' => 'Clinic / day hospital', 'hospital' => 'Hospital', 'pharmacy' => 'Pharmacy', 'radiology' => 'Radiology / imaging', 'lab' => 'Laboratory',
        'allied' => 'Allied health (physio, dental, optometry…)', 'transport' => 'Patient transport / fleet', 'corporate' => 'Corporate (employee wellness)',
        'scheme' => 'Medical scheme / insurer', 'partner' => 'Partner / supplier', 'other' => 'Other',
    ];

    public const PROVINCES = ['GP' => 'Gauteng', 'WC' => 'Western Cape', 'KZN' => 'KwaZulu-Natal', 'EC' => 'Eastern Cape', 'FS' => 'Free State',
        'LP' => 'Limpopo', 'MP' => 'Mpumalanga', 'NW' => 'North West', 'NC' => 'Northern Cape'];

    public const CUSTOMER_STATUSES = ['prospect' => 'Prospect', 'active' => 'Active', 'at_risk' => 'At risk', 'churned' => 'Churned'];

    public const CUSTOMER_COLORS = ['prospect' => 'info', 'active' => 'success', 'at_risk' => 'warning', 'churned' => 'gray'];

    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Schema::hasTable('crm_leads') && Schema::hasTable('crm_contracts');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }

    /** view = see the CRM; manage = change leads, customers, proposals and contracts; setup = statuses, items, templates. */
    /** Patients, drivers and practice / provider users never get the CRM, whatever a role grants (same rule as Accounting). */
    public const NO_CRM_ROLES = [User::ROLE_PATIENT, User::ROLE_DRIVER, User::ROLE_PHARMACY_ADMIN, User::ROLE_THIRD_PARTY,
        User::ROLE_DOCTOR, User::ROLE_CLINIC_ADMIN, User::ROLE_PRACTICE_RECEPTION];

    public static function can(string $level = 'view', ?User $u = null): bool
    {
        if (! self::ready()) {
            return false;
        }
        if ($u && $u->id !== auth()->id()) {
            return $u->status === 'active' && ! in_array($u->role, self::NO_CRM_ROLES, true) && match ($level) {
                'manage' => $u->hasPermission('crm.manage'),
                'setup' => $u->hasPermission('crm.setup'),
                default => $u->hasPermission('crm.view') || $u->hasPermission('crm.manage') || $u->hasPermission('sales.view') || $u->hasPermission('sales.manage'),
            };
        }

        return match ($level) {
            'manage' => Acc::can('crm_manage'),
            'setup' => Acc::can('crm_setup'),
            default => Acc::can('crm'),
        };
    }

    /** Staff who can own leads, customers and proposals. */
    public static function staff(): Collection
    {
        return User::query()->where('status', 'active')->whereNotIn('role', self::NO_CRM_ROLES)->orderBy('name')->get()
            ->filter(fn (User $u) => self::can('manage', $u))->values();
    }

    /** Everyone with CRM access (view or manage): project teams and task assignees. */
    public static function team(): Collection
    {
        return User::query()->where('status', 'active')->whereNotIn('role', self::NO_CRM_ROLES)->orderBy('name')->get()
            ->filter(fn (User $u) => self::can('view', $u))->values();
    }

    public static function teamOptions(): array
    {
        return self::team()->pluck('name', 'id')->all();
    }

    public static function staffOptions(): array
    {
        return self::staff()->pluck('name', 'id')->all();
    }

    public static function notify(Collection|User|null $users, string $title, string $body, ?string $url = null, string $color = 'info', string $icon = 'heroicon-o-briefcase'): void
    {
        $users = $users instanceof User ? collect([$users]) : collect($users)->filter();
        if ($users->isEmpty()) {
            return;
        }
        try {
            $n = Notification::make()->title($title)->body($body)->icon($icon)->iconColor($color);
            if ($url) {
                $n->actions([Action::make('open')->label('Open')->url($url)->markAsRead()]);
            }
            $n->sendToDatabase($users->unique('id')->values());
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Proposal / contract text: Markdown, with any raw HTML stripped and unsafe links blocked. */
    public static function markdown(?string $text): string
    {
        return Str::markdown((string) $text, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public static function money(float|int|string|null $v): string
    {
        return 'R '.number_format((float) $v, 2, '.', ' ');
    }

    /** A signature drawn on screen: a PNG data URL, not too big. */
    public static function validSignature(?string $data): bool
    {
        return is_string($data) && str_starts_with($data, 'data:image/png;base64,') && strlen($data) < 400_000
            && ($bin = base64_decode(substr($data, 22), true)) !== false && str_starts_with($bin, "\x89PNG");
    }
}
