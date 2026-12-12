<?php

namespace App\Services\Field;

use App\Models\AuditLog;
use App\Models\Field\Consent;
use App\Models\Setting;
use App\Models\User;
use App\Services\Crm\Crm;
use App\Services\Sales\Sales;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Field work (officers' attendance, GPS visits, transport): who may do it, who may see the location logs, the POPIA
 * location notice, and the settings. Location is only ever read when the officer taps a button.
 */
class Field
{
    /** Sees officers' attendance, GPS readings and transport reconciliation. Every view is written to the audit log. */
    public const PERMISSION = 'field-tracking.view';

    /** Bump when the notice text changes in substance: everyone is asked to read it again. */
    public const NOTICE_VERSION = '2026-12';

    public const AUDIT_TYPE = 'field-tracking';

    /** Transport expense categories (HR claims) reconciled against verified visits. */
    public const TRANSPORT = ['mileage', 'fuel', 'travel'];

    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Schema::hasTable('field_shifts') && Schema::hasColumn('sales_visits', 'kind');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }

    /** Field staff: sales reps and CRM officers. */
    public static function can(?User $u = null): bool
    {
        $u ??= Auth::user();

        return $u && (Sales::can('view', $u) || Crm::can('view', $u));
    }

    /** Chairperson, executive director, HR / administration: whoever has the permission. */
    public static function canTrack(?User $u = null): bool
    {
        $u ??= Auth::user();

        return $u && $u->status === 'active' && $u->hasPermission(self::PERMISSION);
    }

    /** @return list<string> */
    public static function notice(): array
    {
        return [
            'Prompt Aid reads your phone\'s location only when you tap Start my day, End my day, Check in or Check out on a visit. It is never tracked in the background or outside working hours.',
            'We use it to confirm attendance and field visits, and to check transport claims against the monthly transport budget.',
            'Only the Chairperson, the Executive Director (Business Coordination) and authorised HR / administration staff can see these records, and every time they look it is logged.',
            'Exact coordinates are deleted after '.self::retentionDays().' days; the visit record (who, when, on site or not) is kept for reconciliation.',
            'You may ask HR to see the location records kept about you. You can withdraw this acknowledgement through HR, but GPS-verified attendance and visits are part of the field officer role.',
        ];
    }

    public static function hasConsent(?User $u): bool
    {
        return $u && self::ready() && Consent::query()->where('user_id', $u->id)->where('notice_version', self::NOTICE_VERSION)->whereNull('revoked_at')->exists();
    }

    public static function consentOf(User $u): ?Consent
    {
        return Consent::query()->where('user_id', $u->id)->whereNull('revoked_at')->latest('consented_at')->first();
    }

    public function consent(User $u, bool $agreed): Consent
    {
        if (! $agreed) {
            throw ValidationException::withMessages(['agree' => 'Tick the box to confirm you have read the notice.']);
        }
        if (! self::can($u)) {
            throw ValidationException::withMessages(['agree' => 'Only field staff record attendance and visits.']);
        }

        return self::consentOf($u)?->notice_version === self::NOTICE_VERSION ? self::consentOf($u) : Consent::query()->create([
            'user_id' => $u->id, 'notice_version' => self::NOTICE_VERSION, 'consented_at' => now(),
            'ip' => Request::ip(), 'user_agent' => mb_substr((string) Request::userAgent(), 0, 255),
        ]);
    }

    /** HR withdraws it (on the officer's request): no more GPS check-ins until they acknowledge again. */
    public function revoke(User $officer, User $by): void
    {
        if (! self::canTrack($by)) {
            throw ValidationException::withMessages(['user' => 'Only HR / administration can do this.']);
        }
        Consent::query()->where('user_id', $officer->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /** Throws unless the officer has acknowledged the current notice. */
    public static function requireConsent(User $u): void
    {
        if (self::ready() && ! self::hasConsent($u)) {
            throw ValidationException::withMessages(['consent' => 'Read and accept the location notice first (the "Location notice" button on My day).']);
        }
    }

    public static function budget(): float
    {
        return max(0, (float) Setting::get('field_transport_budget', 0));
    }

    public static function retentionDays(): int
    {
        return max(90, (int) Setting::get('field_location_retention_days', 365));
    }

    public function saveSettings(array $d, User $by): void
    {
        if (! self::canTrack($by)) {
            throw ValidationException::withMessages(['budget' => 'Only someone who may see field tracking can change these settings.']);
        }
        $budget = round((float) ($d['budget'] ?? 0), 2);
        $days = (int) ($d['retention_days'] ?? 365);
        if ($budget < 0) {
            throw ValidationException::withMessages(['budget' => 'The budget cannot be negative.']);
        }
        if ($days < 90 || $days > 1825) {
            throw ValidationException::withMessages(['retention_days' => 'Keep coordinates between 90 days and 5 years.']);
        }
        Setting::set('field_transport_budget', $budget);
        Setting::set('field_location_retention_days', $days);
    }

    /** Write "who looked at whose location records" to the audit log. */
    public static function logView(string $what, ?int $officerId = null, array $context = []): void
    {
        try {
            AuditLog::query()->create(['user_id' => Auth::id(), 'event' => 'viewed', 'auditable_type' => self::AUDIT_TYPE, 'auditable_id' => $officerId ?? 0,
                'old_values' => null, 'new_values' => ['what' => $what] + $context, 'ip' => Request::ip()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Validated GPS reading or a friendly error. @return array{0: float, 1: float, 2: ?int} */
    public static function point(mixed $lat, mixed $lng, mixed $accuracy, string $field = 'location'): array
    {
        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180 || ((float) $lat == 0.0 && (float) $lng == 0.0)) {
            throw ValidationException::withMessages([$field => 'We couldn\'t read your location. Allow location for this site and try again.']);
        }

        return [round((float) $lat, 7), round((float) $lng, 7), is_numeric($accuracy) ? (int) min(max(round((float) $accuracy), 0), 100000) : null];
    }
}
