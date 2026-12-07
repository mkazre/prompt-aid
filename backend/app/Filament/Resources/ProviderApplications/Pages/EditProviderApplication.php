<?php

namespace App\Filament\Resources\ProviderApplications\Pages;

use App\Contracts\NotificationDispatcherInterface;
use App\Filament\Resources\ProviderApplications\ProviderApplicationResource;
use App\Models\Clinic;
use App\Models\DoctorProfile;
use App\Models\Pharmacy;
use App\Models\ProviderApplication;
use App\Models\User;
use App\Services\Onboarding\ProviderSignup;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use App\Services\Crm\ProviderGate;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class EditProviderApplication extends EditRecord
{
    protected static string $resource = ProviderApplicationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Without the gate migration: the old single approval step (super admin only).
            Action::make('approve')
                ->label('Approve')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (ProviderApplication $record): bool => ! ProviderGate::ready() && in_array($record->status, [
                    ProviderApplication::STATUS_SUBMITTED, ProviderApplication::STATUS_UNDER_REVIEW,
                ], true))
                ->action(function (ProviderApplication $record): void {
                    try {
                        $this->approve($record);
                        $this->refreshFormData(['status', 'reviewed_by', 'reviewed_at']);
                    } catch (RuntimeException $e) {
                        Notification::make()
                            ->title('Could not approve')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            // Stage 1: intake.
            Action::make('intake')
                ->label('Complete intake')
                ->icon('heroicon-o-clipboard-document-check')
                ->color('warning')
                ->modalWidth('2xl')
                ->modalHeading('Stage 1 · Complete intake')
                ->modalDescription('Save any changes to the details first. After this, a different authorised person checks the registers and approves.')
                ->visible(fn (ProviderApplication $record): bool => ProviderGate::canIntake($record, Auth::user()))
                ->fillForm(fn (ProviderApplication $record): array => ['recruited_by' => ProviderGate::recruiterFor($record), 'checklist' => (array) $record->intake_checklist])
                ->schema(fn (ProviderApplication $record): array => [
                    CheckboxList::make('checklist')->label('Checklist')->options(ProviderGate::checklist($record->type))->required()->bulkToggleable(),
                    Select::make('recruited_by')->label('Recruited by')->options(fn () => \App\Services\Crm\Crm::teamOptions())->searchable()
                        ->helperText('The officer who brought this provider in. They cannot verify it.'),
                    Textarea::make('intake_notes')->label('Notes for the verifier')->rows(3)->maxLength(3000),
                ])
                ->action(function (ProviderApplication $record, array $data): void {
                    $this->gate(fn () => app(ProviderGate::class)->completeIntake($record, Auth::user(), (array) ($data['checklist'] ?? []), $data['intake_notes'] ?? null,
                        ! empty($data['recruited_by']) ? (int) $data['recruited_by'] : null), 'Intake complete — sent for verification');
                }),
            // Stage 2: verification by someone else, then go live.
            Action::make('verify')
                ->label('Verify & approve')
                ->icon('heroicon-o-shield-check')
                ->color('success')
                ->modalWidth('3xl')
                ->modalHeading('Stage 2 · Verify & approve')
                ->modalDescription('Check each item against the official register or source and record a reference. The provider goes live only when every check is confirmed.')
                ->modalSubmitActionLabel('Verify & approve')
                ->visible(fn (ProviderApplication $record): bool => ProviderGate::ready() && ProviderGate::stage($record) === 'verification')
                ->disabled(fn (ProviderApplication $record): bool => ! ProviderGate::canVerify($record, Auth::user()))
                ->tooltip(fn (ProviderApplication $record): ?string => ProviderGate::canVerify($record, Auth::user()) ? null : ProviderGate::whyNotVerify($record, Auth::user()))
                ->schema(fn (ProviderApplication $record): array => collect(ProviderGate::checks($record->type))->map(fn (string $label, string $key) => Grid::make(3)->schema([
                    Toggle::make("checks.$key.ok")->label($label)->inline(false)->columnSpan(2)->accepted(),
                    TextInput::make("checks.$key.reference")->label('Reference')->placeholder('Register no., date checked, who you spoke to')->required()->minLength(3)->maxLength(255),
                ]))->values()->all())
                ->action(function (ProviderApplication $record, array $data): void {
                    $ok = $this->gate(fn () => app(ProviderGate::class)->verifyAndApprove($record, Auth::user(), (array) ($data['checks'] ?? []), fn (ProviderApplication $locked) => $this->approve($locked)));
                    if ($ok) {
                        $this->refreshFormData(['status', 'reviewed_by', 'reviewed_at']);
                    }
                }),
            Action::make('sendBack')
                ->label('Send back to intake')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('gray')
                ->visible(fn (ProviderApplication $record): bool => ProviderGate::ready() && ProviderGate::stage($record) === 'verification'
                    && (bool) Auth::user()?->hasPermission(ProviderGate::PERMISSION))
                ->schema([Textarea::make('reason')->label('What is missing or wrong?')->required()->rows(3)->maxLength(3000)])
                ->action(function (ProviderApplication $record, array $data): void {
                    if ($this->gate(fn () => app(ProviderGate::class)->sendBack($record, Auth::user(), (string) $data['reason']), 'Sent back to intake')) {
                        $this->refreshFormData(['status']);
                    }
                }),
            Action::make('reject')
                ->label('Reject')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (ProviderApplication $record): bool => in_array($record->status, [
                    ProviderApplication::STATUS_SUBMITTED, ProviderApplication::STATUS_UNDER_REVIEW,
                ], true) && (! ProviderGate::ready() || ProviderApplicationResource::canChangeDetails() || (bool) Auth::user()?->hasPermission(ProviderGate::PERMISSION)))
                ->schema([
                    Textarea::make('rejection_reason')->required()->columnSpanFull(),
                ])
                ->action(function (array $data, ProviderApplication $record, NotificationDispatcherInterface $notifier): void {
                    $record->update([
                        'status' => ProviderApplication::STATUS_REJECTED,
                        'rejection_reason' => $data['rejection_reason'],
                        'reviewed_by' => Auth::id(),
                        'reviewed_at' => now(),
                    ]);

                    // Applicant may not have a User account yet — build a
                    // transient (unsaved) one purely to carry name/email
                    // through the shared notifier contract.
                    $applicant = new User(['name' => $record->contact_name, 'email' => $record->email]);
                    $notifier->email(
                        $applicant,
                        'Your Prompt Aid provider application',
                        "Hi {$record->contact_name}, your application for {$record->business_name} was not approved.\n\nReason: {$data['rejection_reason']}\n\nYou're welcome to re-apply once this is addressed.",
                    );

                    // App sign-up: the login stays inactive; the sign-in screen shows the reason.
                    if ($record->user_id && ($u = User::query()->find($record->user_id))) {
                        $u->forceFill(['status' => 'inactive'])->save();
                        $u->tokens()->delete();
                    }

                    $this->refreshFormData(['status', 'rejection_reason', 'reviewed_by', 'reviewed_at']);
                    Notification::make()->title('Application rejected')->success()->send();
                }),
            DeleteAction::make()->visible(fn (ProviderApplication $record): bool => ProviderApplicationResource::canDelete($record)),
        ];
    }

    /** Verify-only people see the details but have nothing to save. */
    protected function getFormActions(): array
    {
        return ProviderApplicationResource::canChangeDetails() ? parent::getFormActions() : [];
    }

    /** Runs a gate step; shows the reason when it is refused. Returns false when it did not happen. */
    private function gate(callable $fn, ?string $success = null): bool
    {
        try {
            $fn();
        } catch (\Illuminate\Validation\ValidationException $e) {
            Notification::make()->title('Not done')->body(collect($e->errors())->flatten()->first() ?? $e->getMessage())->danger()->persistent()->send();

            return false;
        } catch (RuntimeException $e) {
            Notification::make()->title('Could not approve')->body($e->getMessage())->danger()->persistent()->send();

            return false;
        }
        if ($success) {
            Notification::make()->title($success)->success()->send();
        }
        $this->record->refresh();
        $this->refreshFormData(['status']);

        return true;
    }

    /**
     * Approving creates the real, live provider record so the pipeline
     * actually onboards someone rather than just changing a status label.
     * Doctor/pharmacy applications also need a login, so a User is created
     * with a system-generated temporary password and emailed to them —
     * clinics don't need one (Clinic::clinic_admin_id is nullable), so an
     * admin attaches a clinic_admin later via the Clinic resource.
     */
    protected function approve(ProviderApplication $record): void
    {
        DB::transaction(function () use ($record): void {
            match ($record->type) {
                ProviderApplication::TYPE_CLINIC => $this->approveClinic($record),
                ProviderApplication::TYPE_DOCTOR => $this->approveDoctor($record),
                ProviderApplication::TYPE_PHARMACY => $this->approvePharmacy($record),
                default => $this->approveManually($record),
            };

            $record->update([
                'status' => ProviderApplication::STATUS_APPROVED,
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
            ]);
        });
    }

    protected function approveClinic(ProviderApplication $record): void
    {
        $admin = $record->user_id ? app(ProviderSignup::class)->activateLinkedUser($record, User::ROLE_CLINIC_ADMIN) : null;
        $meta = (array) $record->meta;
        $clinic = Clinic::create([
            'clinic_admin_id' => $admin?->id,
            'name' => $record->business_name,
            'slug' => $this->uniqueSlug(Clinic::class, $record->business_name),
            'phone' => $record->phone,
            'email' => $record->email,
            'address' => trim(($meta['address'] ?? '').(! empty($meta['city']) ? ', '.$meta['city'] : '')) ?: 'To be confirmed',
            'status' => 'active',
        ]);

        Notification::make()
            ->title('Clinic created')
            ->body("\"{$clinic->name}\" is now live with placeholder details. Visit its profile to fill in the address, hours, specialties and assign a clinic admin.")
            ->success()
            ->send();
    }

    protected function approveDoctor(ProviderApplication $record): void
    {
        $user = $this->createOrReuseUser($record, User::ROLE_DOCTOR);

        if ($user->doctorProfile) {
            Notification::make()
                ->title('Doctor profile already exists')
                ->body("{$record->email} already has a doctor profile — nothing new was created.")
                ->warning()
                ->send();

            return;
        }

        DoctorProfile::create([
            'user_id' => $user->id,
            'specialization' => ((array) $record->meta)['specialization'] ?? 'General practice',
            'registration_no' => $record->hpcsa_sapc_no ?: $record->registration_no,
            'status' => 'active',
            'is_accepting_appointments' => false,
        ]);

        Notification::make()
            ->title('Doctor profile created')
            ->body(($record->user_id ? "{$record->email} can now sign in with the password they chose. " : "A login was created for {$record->email} and a temporary password was emailed to them. ")."Visit their profile to fill in specialization, fees and availability before they start accepting bookings.")
            ->success()
            ->send();
    }

    protected function approvePharmacy(ProviderApplication $record): void
    {
        $user = $this->createOrReuseUser($record, User::ROLE_PHARMACY_ADMIN);

        $pharmacy = Pharmacy::create([
            'vendor_id' => $user->id,
            'name' => $record->business_name,
            'slug' => $this->uniqueSlug(Pharmacy::class, $record->business_name),
            'phone' => $record->phone,
            'email' => $record->email,
            'address' => ((array) $record->meta)['address'] ?? null,
            'city' => ((array) $record->meta)['city'] ?? null,
            'status' => 'active',
        ]);

        Notification::make()
            ->title('Pharmacy created')
            ->body("\"{$pharmacy->name}\" is now live with placeholder details".($record->user_id ? ". Its owner ({$record->email}) can now sign in with the password they chose." : ", and a login was emailed to {$record->email}.")." Visit its profile to fill in the address, delivery fee and product catalogue.")
            ->success()
            ->send();
    }

    protected function approveManually(ProviderApplication $record): void
    {
        // App sign-up (lab / radiology / allied): activate their login + create the partner profile.
        if ($record->type === ProviderApplication::TYPE_THIRD_PARTY && $record->user_id) {
            $signup = app(ProviderSignup::class);
            $user = $signup->activateLinkedUser($record, User::ROLE_THIRD_PARTY);
            $signup->partnerProfile($record, $user);
            Notification::make()
                ->title('Partner approved')
                ->body("{$record->email} can now sign in (app or /partner) with the password they chose. Fill in the rest of their profile under Partners.")
                ->success()
                ->send();

            return;
        }

        Notification::make()
            ->title('Marked approved')
            ->body("This provider type needs a manual record — create it via the matching resource, using {$record->business_name} / {$record->email} as a starting point.")
            ->warning()
            ->send();
    }

    /**
     * Reuses an existing User by email rather than risking a duplicate
     * account (and a unique-constraint failure) if this applicant already
     * has a login. Only creates + emails a temporary password when new.
     *
     * @throws RuntimeException if an existing account exists under a
     *         different role — thrown (rather than a notification + null)
     *         so it unwinds the whole DB::transaction in approve(), leaving
     *         the application record at its original status instead of
     *         being marked approved with nothing actually created.
     */
    protected function createOrReuseUser(ProviderApplication $record, string $role): User
    {
        // App sign-up: the applicant already has a login with their own password — just activate it.
        if ($linked = app(ProviderSignup::class)->activateLinkedUser($record, $role)) {
            return $linked;
        }

        $existing = User::query()->where('email', $record->email)->first();

        if ($existing) {
            // Reusing an account is only safe when it's already the right
            // kind of account — silently attaching a DoctorProfile/Pharmacy
            // to e.g. an existing patient login would leave them unable to
            // reach it (role still 'patient') while quietly exposing
            // clinical/vendor data under an account nobody's watching for it.
            if ($existing->role !== $role) {
                throw new RuntimeException("{$record->email} already has a '{$existing->role}' account — approving would attach a {$role} profile to the wrong kind of login. Resolve this manually (e.g. a different email, or change that account's role first) before approving.");
            }

            return $existing;
        }

        $temporaryPassword = Str::password(16);

        $user = User::create([
            'name' => $record->contact_name,
            'email' => $record->email,
            'phone' => $record->phone,
            'password' => Hash::make($temporaryPassword),
            'role' => $role,
            'status' => 'active',
        ]);

        app(NotificationDispatcherInterface::class)->email(
            $user,
            'Your Prompt Aid account is ready',
            "Hi {$record->contact_name}, your provider application for {$record->business_name} was approved.\n\nLogin email: {$record->email}\nTemporary password: {$temporaryPassword}\n\nPlease log in and change your password as soon as possible.",
            // Never mirror the temporary password into the in-app feed.
            ['in_app' => false],
        );

        app(\App\Services\Notifications\InAppNotifier::class)->send(
            $user,
            'account',
            'Welcome to Prompt Aid',
            "Your provider application for {$record->business_name} was approved. Please change your temporary password.",
        );

        return $user;
    }

    protected function uniqueSlug(string $modelClass, string $name): string
    {
        $base = Str::slug($name) ?: 'provider';
        $slug = $base;
        $suffix = 1;

        while ($modelClass::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-".(++$suffix);
        }

        return $slug;
    }
}
