<?php

namespace App\Services\Crm;

use App\Filament\Resources\ProviderApplications\ProviderApplicationResource;
use App\Models\Crm\Department;
use App\Models\Crm\Lead;
use App\Models\ProviderApplication;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * The locked two-stage provider verification gate.
 *  Stage 1 (intake): an officer checks the application is complete: documents, numbers, checklist.
 *  Stage 2 (verification): a different, authorised person confirms each register check and only then
 *  does the provider go live. Nobody verifies their own intake or their own recruit, the super admin included.
 */
class ProviderGate
{
    public const PERMISSION = 'provider-verification.approve';

    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Schema::hasColumn('provider_applications', 'intake_at');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }

    /** intake | verification | approved | rejected */
    public static function stage(ProviderApplication $a): string
    {
        return match ($a->status) {
            ProviderApplication::STATUS_APPROVED => 'approved',
            ProviderApplication::STATUS_REJECTED => 'rejected',
            default => $a->intake_at ? 'verification' : 'intake',
        };
    }

    public const STAGES = ['intake' => 'Stage 1 · Intake', 'verification' => 'Stage 2 · Verification', 'approved' => 'Live', 'rejected' => 'Rejected'];

    /** Stage 1: what the intake officer confirms, by type of provider. */
    public static function checklist(string $type): array
    {
        $common = [
            'contact' => 'Contact person and phone number confirmed (spoke to them)',
            'documents' => 'All required documents uploaded, readable and in date',
            'identity' => 'ID of the owner / responsible person on file',
        ];

        return $common + match ($type) {
            ProviderApplication::TYPE_DOCTOR => [
                'hpcsa' => 'HPCSA registration number recorded',
                'qualification' => 'Qualification certificate on file',
                'indemnity' => 'Professional indemnity cover on file',
                'practice_no' => 'BHF practice number recorded (if in private practice)',
            ],
            ProviderApplication::TYPE_PHARMACY => [
                'sapc' => 'SAPC pharmacy registration number recorded',
                'pharmacist' => 'Responsible pharmacist named and their SAPC number on file',
                'licence' => 'Pharmacy licence (Department of Health) on file',
            ],
            ProviderApplication::TYPE_CLINIC => [
                'practice_no' => 'BHF practice number recorded',
                'registration' => 'Company / practice registration (CIPC) on file',
                'indemnity' => 'Indemnity / liability cover on file',
            ],
            default => [
                'council' => 'Registration with the relevant council recorded (HPCSA, SAPC, SANC, etc.)',
                'accreditation' => 'Licence or accreditation on file (e.g. lab accreditation, radiation licence)',
            ],
        };
    }

    /** Stage 2: what the verifier confirms against the official registers, with a reference for each. */
    public static function checks(string $type): array
    {
        return match ($type) {
            ProviderApplication::TYPE_DOCTOR => [
                'hpcsa_register' => 'HPCSA online register: registered, active, in the right category',
                'practice_register' => 'BHF / PCNS: practice number valid (or "not in private practice")',
            ],
            ProviderApplication::TYPE_PHARMACY => [
                'sapc_register' => 'SAPC register: pharmacy and responsible pharmacist registered and active',
                'licence_check' => 'Pharmacy licence matches the premises and owner',
            ],
            ProviderApplication::TYPE_CLINIC => [
                'practice_register' => 'BHF / PCNS: practice number valid',
                'cipc_check' => 'CIPC: company active and the directors match',
            ],
            default => [
                'council_register' => 'Council register: registered and active',
                'accreditation_check' => 'Accreditation / licence confirmed with the issuer',
            ],
        } + [
            'documents_match' => 'Documents match the application (names, numbers, expiry dates)',
            'no_adverse' => 'No sanctions or adverse findings (council, fraud lists, news)',
        ];
    }

    /** The intake officer must not be the verifier, and neither may whoever recruited the provider. */
    public static function canVerify(ProviderApplication $a, ?User $u): bool
    {
        return $u && self::ready() && self::stage($a) === 'verification' && $u->hasPermission(self::PERMISSION)
            && $u->id !== $a->intake_by && $u->id !== $a->recruited_by;
    }

    public static function whyNotVerify(ProviderApplication $a, ?User $u): ?string
    {
        if (! $u || ! $u->hasPermission(self::PERMISSION)) {
            return 'You are not authorised to verify providers.';
        }
        if ($u->id === $a->intake_by) {
            return 'You completed the intake, so someone else must verify it.';
        }
        if ($u->id === $a->recruited_by) {
            return 'You recruited this provider, so someone else must verify it.';
        }

        return null;
    }

    public static function canIntake(ProviderApplication $a, ?User $u): bool
    {
        return $u && self::ready() && self::stage($a) === 'intake' && $u->hasPermission('provider-applications.edit');
    }

    /** The officer whose lead this was: the default "recruited by". */
    public static function recruiterFor(ProviderApplication $a): ?int
    {
        return $a->recruited_by ?: (Crm::ready() ? Lead::query()->where('origin_type', ProviderApplication::class)->where('origin_id', $a->id)->value('assigned_to') : null);
    }

    /** Everyone who may verify: told when an application reaches stage 2. */
    public static function verifiers(): Collection
    {
        return User::query()->where('status', 'active')->whereNotIn('role', Crm::NO_CRM_ROLES)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->hasPermission(self::PERMISSION))->values();
    }

    /** Stage 1 → 2. */
    public function completeIntake(ProviderApplication $a, User $by, array $ticked, ?string $notes, ?int $recruitedBy): ProviderApplication
    {
        if (! self::canIntake($a, $by)) {
            throw ValidationException::withMessages(['checklist' => 'This application is not waiting for intake, or you may not do intake.']);
        }
        $missing = array_diff(array_keys(self::checklist($a->type)), array_values(array_filter($ticked, 'is_string')));
        if ($missing) {
            throw ValidationException::withMessages(['checklist' => 'Tick every item first. Still open: '.collect($missing)->map(fn ($k) => self::checklist($a->type)[$k])->implode('; ').'.']);
        }
        if (! $a->documents()->exists()) {
            throw ValidationException::withMessages(['checklist' => 'Upload at least one document (in the Documents section below) before intake is complete.']);
        }
        if (in_array($a->type, [ProviderApplication::TYPE_DOCTOR, ProviderApplication::TYPE_PHARMACY], true) && trim((string) $a->hpcsa_sapc_no) === '') {
            throw ValidationException::withMessages(['checklist' => 'Record the '.($a->type === ProviderApplication::TYPE_DOCTOR ? 'HPCSA' : 'SAPC').' number on the application first (and save).']);
        }
        if ($recruitedBy && ! User::query()->whereKey($recruitedBy)->exists()) {
            $recruitedBy = null;
        }
        $a->forceFill([
            'intake_checklist' => array_values(array_intersect(array_keys(self::checklist($a->type)), $ticked)),
            'intake_notes' => trim((string) $notes) !== '' ? mb_substr(trim((string) $notes), 0, 3000) : null,
            'intake_by' => $by->id, 'intake_at' => now(),
            'recruited_by' => $recruitedBy ?: self::recruiterFor($a),
            'department_id' => $a->department_id ?: (DepartmentService::ready() ? Department::onboardingId() : null),
            'status' => ProviderApplication::STATUS_UNDER_REVIEW, 'sent_back_reason' => null,
        ])->save();
        $who = self::verifiers()->reject(fn (User $u) => in_array($u->id, [$by->id, $a->recruited_by], true));
        if ($who->isNotEmpty()) {
            Crm::notify($who, 'Provider ready for verification: '.$a->business_name, 'Intake done by '.$by->name.'. Check the registers and approve.',
                ProviderApplicationResource::getUrl('edit', ['record' => $a], panel: 'admin'), 'warning', 'heroicon-o-shield-check');
        }

        return $a->fresh();
    }

    /** Stage 2 → back to stage 1, with the reason. */
    public function sendBack(ProviderApplication $a, User $by, string $reason): ProviderApplication
    {
        if (self::stage($a) !== 'verification' || ! $by->hasPermission(self::PERMISSION)) {
            throw ValidationException::withMessages(['reason' => 'Only a verifier can send an application back.']);
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Say what is missing or wrong.']);
        }
        $officer = $a->intake_by;
        $a->forceFill(['intake_at' => null, 'intake_by' => null, 'intake_checklist' => null, 'sent_back_reason' => mb_substr($reason, 0, 3000),
            'status' => ProviderApplication::STATUS_SUBMITTED])->save();
        if ($officer && ($u = User::query()->find($officer)) && $u->id !== $by->id) {
            Crm::notify($u, 'Sent back to intake: '.$a->business_name, mb_strimwidth($reason, 0, 140, '…'),
                ProviderApplicationResource::getUrl('edit', ['record' => $a], panel: 'admin'), 'danger', 'heroicon-o-arrow-uturn-left');
        }

        return $a->fresh();
    }

    /**
     * Stage 2: every register check confirmed with a reference, then $goLive (which creates the clinic / doctor /
     * pharmacy and the login) runs in the same transaction, so nothing goes live unless the checks are recorded.
     */
    public function verifyAndApprove(ProviderApplication $a, User $by, array $checks, callable $goLive): ProviderApplication
    {
        if (! self::canVerify($a, $by)) {
            throw ValidationException::withMessages(['checks' => self::stage($a) !== 'verification' ? 'This application has not been through intake.' : (self::whyNotVerify($a, $by) ?? 'You may not verify this application.')]);
        }
        $record = [];
        foreach (self::checks($a->type) as $key => $label) {
            $c = (array) ($checks[$key] ?? []);
            $ref = trim((string) ($c['reference'] ?? ''));
            if (empty($c['ok'])) {
                throw ValidationException::withMessages(['checks' => 'Confirm: '.$label.'.']);
            }
            if (mb_strlen($ref) < 3) {
                throw ValidationException::withMessages(['checks' => 'Give a reference (register number, search date, who you spoke to) for: '.$label.'.']);
            }
            $record[$key] = ['label' => $label, 'reference' => mb_substr($ref, 0, 255)];
        }
        DB::transaction(function () use ($a, $by, $record, $goLive) {
            $locked = ProviderApplication::query()->lockForUpdate()->findOrFail($a->id);
            if (self::stage($locked) !== 'verification') {
                throw ValidationException::withMessages(['checks' => 'Someone else has already dealt with this application.']);
            }
            $goLive($locked);
            $locked->forceFill(['verification_checks' => $record + ['_at' => now()->toIso8601String()], 'verified_by' => $by->id, 'verified_at' => now(),
                'status' => ProviderApplication::STATUS_APPROVED, 'reviewed_by' => $by->id, 'reviewed_at' => now()])->save();
        });
        $tell = User::query()->whereIn('id', collect([$a->intake_by, $a->recruited_by])->filter()->unique()->reject(fn ($id) => $id === $by->id))->get();
        if ($tell->isNotEmpty()) {
            Crm::notify($tell, 'Provider approved: '.$a->business_name, 'Verified by '.$by->name.'. They are now live.',
                ProviderApplicationResource::getUrl('edit', ['record' => $a], panel: 'admin'), 'success', 'heroicon-o-check-badge');
        }

        return $a->fresh();
    }
}
