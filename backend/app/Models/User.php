<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, \App\Concerns\Auditable;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_CLINIC_ADMIN = 'clinic_admin';

    public const ROLE_DOCTOR = 'doctor';

    public const ROLE_DRIVER = 'driver';

    public const ROLE_PATIENT = 'patient';

    public const ROLE_THIRD_PARTY = 'third_party';

    public const ROLE_PHARMACY_ADMIN = 'pharmacy_admin';

    /** Practice receptionist / secretary linked to one or more clinics (practice_staff). */
    public const ROLE_PRACTICE_RECEPTION = 'practice_reception';

    /** Prompt Aid's own staff with no admin duties: /staff shows only My workspace (self-service). */
    public const ROLE_EMPLOYEE = 'employee';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'role_id',
        'avatar',
        'status',
        'referral_code',
        'referred_by_user_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function doctorProfile(): HasOne
    {
        return $this->hasOne(DoctorProfile::class);
    }

    /** Who invited this user (referral programme, see ReferralService). */
    public function referrer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by_user_id');
    }

    /** Users who signed up with this user's referral code. */
    public function referrals(): HasMany
    {
        return $this->hasMany(self::class, 'referred_by_user_id');
    }

    public function patientProfile(): HasOne
    {
        return $this->hasOne(PatientProfile::class);
    }

    public function driverProfile(): HasOne
    {
        return $this->hasOne(DriverProfile::class);
    }

    public function pharmacy(): HasOne
    {
        return $this->hasOne(Pharmacy::class, 'vendor_id');
    }

    public function clinicsAdministered(): HasMany
    {
        return $this->hasMany(Clinic::class, 'clinic_admin_id');
    }

    public function assignedRole(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function thirdPartyProfile(): HasOne
    {
        return $this->hasOne(ThirdPartyProfile::class);
    }

    /** Sign-in history (App\Support\LoginRecorder). */
    public function loginEvents(): HasMany
    {
        return $this->hasMany(LoginEvent::class);
    }

    public function pharmacies(): HasMany
    {
        return $this->hasMany(Pharmacy::class, 'vendor_id');
    }

    public function isThirdParty(): bool
    {
        return $this->role === self::ROLE_THIRD_PARTY;
    }

    public function isPharmacyAdmin(): bool
    {
        return $this->role === self::ROLE_PHARMACY_ADMIN;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function isClinicAdmin(): bool
    {
        return $this->role === self::ROLE_CLINIC_ADMIN;
    }

    public function isDoctor(): bool
    {
        return $this->role === self::ROLE_DOCTOR;
    }

    public function isDriver(): bool
    {
        return $this->role === self::ROLE_DRIVER;
    }

    public function isPatient(): bool
    {
        return $this->role === self::ROLE_PATIENT;
    }

    public function isPracticeReception(): bool
    {
        return $this->role === self::ROLE_PRACTICE_RECEPTION;
    }

    /** Practices this user works at as reception (practice_staff). */
    public function practiceStaff(): HasMany
    {
        return $this->hasMany(PracticeStaff::class);
    }

    /**
     * Clinic ids this user acts for in practice calls / call records: reception team
     * memberships, administered clinics, and a doctor's own practices.
     *
     * @return array<int, int>
     */
    public function practiceClinicIds(): array
    {
        $ids = [];
        try {
            if ($this->isPracticeReception()) {
                $ids = $this->practiceStaff()->where('is_active', true)->pluck('clinic_id')->all();
            } elseif ($this->isClinicAdmin()) {
                $ids = $this->clinicsAdministered()->pluck('id')->all();
            } elseif ($this->isDoctor() && $this->doctorProfile) {
                $ids = $this->doctorProfile->clinics()->pluck('clinics.id')->all();
            }
        } catch (\Throwable) {
            $ids = [];
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Fine-grained navigation/CRUD permission check for the Staff panel,
     * layered on top of (never replacing) the `role` enum's panel access
     * and tenant scoping. Super admins always pass. When `role_id` is set,
     * the assigned Role's granted keys decide; otherwise we fall back to
     * the enum role's default grant set so existing accounts without a
     * `role_id` keep behaving the way they always have.
     */
    public function hasPermission(string $key): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->role_id) {
            return $this->assignedRole?->grants($key) ?? false;
        }

        $defaults = \App\Support\Permissions::defaultsForEnumRole($this->role);

        return $defaults === '*' || in_array($key, $defaults, true);
    }

    /**
     * Filament panel access, per panel: Staff (/staff) is clinical roles,
     * Vendor (/vendor) is pharmacy vendors, Partner (/partner) is
     * lab/diagnostics and other service partners.
     */
    public function canAccessPanel(\Filament\Panel $panel): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => in_array($this->role, [
                self::ROLE_SUPER_ADMIN,
                self::ROLE_CLINIC_ADMIN,
                self::ROLE_DOCTOR,
                self::ROLE_PRACTICE_RECEPTION,
                self::ROLE_EMPLOYEE,
            ], true),
            'vendor' => $this->role === self::ROLE_PHARMACY_ADMIN,
            'partner' => $this->role === self::ROLE_THIRD_PARTY,
            default => false,
        };
    }
}
