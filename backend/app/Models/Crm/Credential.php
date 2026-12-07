<?php

namespace App\Models\Crm;

use App\Models\Accounting\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A registration, licence or certificate a business customer must keep valid:
 * HPCSA / SAPC / SANC registration, BHF practice number, professional indemnity cover, …
 */
class Credential extends Model
{
    protected $table = 'crm_credentials';

    protected $guarded = ['id'];

    public const TYPES = [
        'hpcsa' => 'HPCSA registration',
        'sapc' => 'SAPC registration (pharmacy / pharmacist)',
        'sanc' => 'SANC registration (nursing)',
        'bhf' => 'BHF practice number',
        'indemnity' => 'Professional indemnity cover',
        'pharmacy_licence' => 'Pharmacy licence (Section 22)',
        'cipc' => 'CIPC company registration',
        'tax' => 'SARS tax compliance (TCS)',
        'bbbee' => 'B-BBEE certificate / affidavit',
        'coid' => 'COIDA letter of good standing',
        'operating_licence' => 'Operating licence (vehicles)',
        'other' => 'Other',
    ];

    /** Short names for tables and badges. */
    public const SHORT = [
        'hpcsa' => 'HPCSA', 'sapc' => 'SAPC', 'sanc' => 'SANC', 'bhf' => 'BHF', 'indemnity' => 'Indemnity', 'pharmacy_licence' => 'Pharmacy licence',
        'cipc' => 'CIPC', 'tax' => 'Tax (TCS)', 'bbbee' => 'B-BBEE', 'coid' => 'COIDA', 'operating_licence' => 'Operating licence', 'other' => 'Other',
    ];

    /** What each kind of customer must hold (used when Settings has no rules saved). */
    public const DEFAULT_RULES = [
        'practice' => ['hpcsa', 'bhf', 'indemnity'],
        'clinic' => ['bhf', 'indemnity', 'cipc'],
        'pharmacy' => ['sapc', 'pharmacy_licence', 'indemnity'],
        'hospital' => ['bhf', 'indemnity', 'cipc', 'operating_licence'],
        'radiology' => ['hpcsa', 'bhf', 'indemnity'],
        'lab' => ['hpcsa', 'bhf', 'indemnity'],
        'allied' => ['hpcsa', 'bhf', 'indemnity'],
        'transport' => ['operating_licence', 'coid'],
        'corporate' => [],
        'scheme' => [],
        'partner' => ['cipc', 'tax'],
        'other' => [],
    ];

    public const STATUSES = ['pending' => 'Waiting for review', 'verified' => 'Verified', 'rejected' => 'Rejected'];

    /** Expiry state => label (what the customer and staff see). */
    public const STATES = ['valid' => 'Valid', 'no_expiry' => 'Valid (no expiry)', 'expiring' => 'Expiring soon', 'expired' => 'Expired',
        'pending' => 'Waiting for review', 'rejected' => 'Rejected'];

    public const STATE_COLORS = ['valid' => 'success', 'no_expiry' => 'success', 'expiring' => 'warning', 'expired' => 'danger', 'pending' => 'info', 'rejected' => 'gray'];

    public const FILE_DISK = 'local';

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date', 'reviewed_at' => 'datetime', 'superseded_at' => 'datetime', 'notified_days' => 'integer'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Not replaced by a newer one. */
    public function scopeCurrent(Builder $q): Builder
    {
        return $q->whereNull('superseded_at');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function shortLabel(): string
    {
        return (self::SHORT[$this->type] ?? $this->type).($this->holder ? ' · '.$this->holder : '');
    }

    /** Days until it expires (negative = expired), or null when it has no expiry date. */
    public function daysLeft(): ?int
    {
        return $this->expires_on ? (int) now()->startOfDay()->diffInDays($this->expires_on->copy()->startOfDay(), false) : null;
    }

    public function state(?int $warnDays = null): string
    {
        if ($this->status === 'pending' || $this->status === 'rejected') {
            return $this->status;
        }
        $d = $this->daysLeft();
        if ($d === null) {
            return 'no_expiry';
        }
        if ($d < 0) {
            return 'expired';
        }

        return $d <= ($warnDays ?? self::warnDays()) ? 'expiring' : 'valid';
    }

    public function stateLabel(): string
    {
        $s = $this->state();
        $d = $this->daysLeft();

        return match ($s) {
            'expiring' => 'Expires in '.$d.' '.($d === 1 ? 'day' : 'days'),
            'expired' => 'Expired '.$this->expires_on->format('j M Y'),
            default => self::STATES[$s] ?? $s,
        };
    }

    /** Notice thresholds from Settings, largest first (e.g. [60, 30, 7]). */
    public static function noticeDays(): array
    {
        $raw = (string) (\App\Models\Accounting\AccountingSetting::current()->credential_notice_days ?? '60,30,7');
        $days = collect(explode(',', $raw))->map(fn ($d) => (int) trim($d))->filter(fn ($d) => $d > 0 && $d <= 365)->unique()->sortDesc()->values()->all();

        return $days ?: [60, 30, 7];
    }

    /** "Expiring soon" starts at the first (largest) notice threshold. */
    public static function warnDays(): int
    {
        return self::$warnCache ??= self::noticeDays()[0];
    }

    private static ?int $warnCache = null;

    /** Forget cached settings (after Settings are saved). */
    public static function flush(): void
    {
        self::$warnCache = null;
    }

    /** Required credential types for a customer segment. */
    public static function requiredFor(?string $segment): array
    {
        $rules = \App\Models\Accounting\AccountingSetting::current()->credential_rules;
        $rules = is_array($rules) && $rules !== [] ? $rules : self::DEFAULT_RULES;

        return array_values(array_intersect(array_keys(self::TYPES), (array) ($rules[$segment ?? 'other'] ?? [])));
    }
}
