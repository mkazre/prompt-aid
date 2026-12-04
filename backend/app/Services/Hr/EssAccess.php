<?php

namespace App\Services\Hr;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Employee;
use App\Models\Hr\ChangeRequest;
use App\Models\User;
use App\Services\Accounting\DocumentMailer;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Employee self-service in /staff: who may approve what, notifications, staff logins for employees, and the bank-detail
 * change requests employees raise themselves.
 *  - Managers approve the leave, timesheets and claims of their direct reports (Employee → Reports to).
 *  - HR (permission "hr.approve" or "payroll.manage", and super admins) can approve anyone's.
 *  - Nobody approves their own requests, except a super admin (e.g. the owner) when there's no-one else.
 */
class EssAccess
{
    /** Roles that can't share a login with a staff account (they sign in to other apps / panels). */
    public const NON_STAFF_ROLES = [User::ROLE_PATIENT, User::ROLE_DRIVER, User::ROLE_PHARMACY_ADMIN, User::ROLE_THIRD_PARTY];

    public static function employee(?User $u = null): ?Employee
    {
        $u ??= Auth::user();

        return $u instanceof User ? Employee::forUser($u) : null;
    }

    public static function isHr(?User $u = null): bool
    {
        $u ??= Auth::user();
        if (! $u instanceof User || $u->status !== 'active' || in_array($u->role, array_merge(self::NON_STAFF_ROLES,
            [User::ROLE_DOCTOR, User::ROLE_CLINIC_ADMIN, User::ROLE_PRACTICE_RECEPTION]), true)) {
            return false;
        }

        return $u->hasPermission('hr.approve') || $u->hasPermission('payroll.manage');
    }

    /** Employees whose requests this user approves (null = everyone, for HR). @return array<int,int>|null */
    public static function teamIds(?User $u = null): ?array
    {
        $u ??= Auth::user();
        if (self::isHr($u)) {
            return null;
        }
        $me = self::employee($u);

        return $me ? Employee::query()->where('manager_id', $me->id)->pluck('id')->all() : [];
    }

    public static function isApprover(?User $u = null): bool
    {
        $ids = self::teamIds($u);

        return $ids === null || $ids !== [];
    }

    public static function canApprove(Employee $e, ?User $u = null): bool
    {
        $u ??= Auth::user();
        if (! $u instanceof User) {
            return false;
        }
        if ($e->user_id === $u->id && ! $u->isSuperAdmin()) {
            return false;
        }
        $ids = self::teamIds($u);

        return $ids === null || in_array($e->id, $ids, true);
    }

    /** @return Collection<int, User> the employee's manager (if they have a login), else HR */
    public static function approversFor(Employee $e): Collection
    {
        $manager = $e->manager?->user;
        if ($manager && $manager->status === 'active' && $manager->id !== $e->user_id) {
            return collect([$manager]);
        }

        return self::hrUsers()->reject(fn (User $u) => $u->id === $e->user_id)->values();
    }

    /** @return Collection<int, User> */
    public static function hrUsers(): Collection
    {
        return User::query()->where('status', 'active')->whereNotIn('role', self::NON_STAFF_ROLES)->get()->filter(fn (User $u) => self::isHr($u))->values();
    }

    public static function notifyApprovers(Employee $e, string $title, string $body, string $tab): void
    {
        self::send(self::approversFor($e), $title, $body, 'heroicon-o-inbox-arrow-down', 'warning', self::url('approvals', ['tab' => $tab]));
    }

    public static function notifyEmployee(?Employee $e, string $title, string $body, string $color = 'info', string $page = 'workspace'): void
    {
        if ($e?->user && $e->user->status === 'active') {
            self::send(collect([$e->user]), $title, $body, $color === 'danger' ? 'heroicon-o-x-circle' : 'heroicon-o-check-circle', $color, self::url($page));
        }
    }

    /** In-app notification to some staff users, with an "Open" button to a My workspace / HR page (see url()). */
    public static function notifyUsers(Collection $users, string $title, string $body, string $page, array $query = [], string $color = 'info', string $icon = 'heroicon-o-bell-alert'): void
    {
        self::send($users, $title, $body, $icon, $color, self::url($page, $query));
    }

    private static function send(Collection $users, string $title, string $body, string $icon, string $color, ?string $url): void
    {
        if ($users->isEmpty()) {
            return;
        }
        try {
            $n = Notification::make()->title($title)->body($body)->icon($icon)->iconColor($color);
            if ($url) {
                $n->actions([Action::make('open')->label('Open')->url($url)->markAsRead()]);
            }
            $n->sendToDatabase($users);
        } catch (\Throwable $e) {
            report($e); // a notification must never stop the request from being saved
        }
    }

    private static function url(string $page, array $query = []): ?string
    {
        $class = [
            'approvals' => \App\Filament\Pages\SelfService\Approvals::class, 'workspace' => \App\Filament\Pages\SelfService\MyWorkspace::class,
            'leave' => \App\Filament\Pages\SelfService\MyLeave::class, 'timesheets' => \App\Filament\Pages\SelfService\MyTimesheets::class,
            'claims' => \App\Filament\Pages\SelfService\MyClaims::class, 'profile' => \App\Filament\Pages\SelfService\MyProfile::class,
            'tasks' => \App\Filament\Pages\SelfService\MyTasks::class, 'performance' => \App\Filament\Pages\SelfService\MyPerformance::class,
            'training' => \App\Filament\Pages\SelfService\MyTraining::class, 'cases' => \App\Filament\Pages\SelfService\MyHrMatters::class,
            'team' => \App\Filament\Pages\SelfService\MyTeam::class,
            'hr_applicants' => \App\Filament\Resources\Talent\Applicants\JobApplicationResource::class,
            'hr_tasks' => \App\Filament\Resources\Talent\Onboarding\ChecklistTaskResource::class,
            'hr_reviews' => \App\Filament\Resources\Talent\Reviews\ReviewResource::class,
            'hr_training' => \App\Filament\Resources\Talent\Training\TrainingRecordResource::class,
            'hr_grievances' => \App\Filament\Resources\Talent\Grievances\GrievanceResource::class,
        ][$page] ?? null;
        try {
            if (! $class) {
                return null;
            }

            return is_subclass_of($class, \Filament\Resources\Resource::class) ? $class::getUrl('index', $query, panel: 'admin') : $class::getUrl($query, panel: 'admin');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Give an employee a /staff login for self-service. Links the existing account if one uses their email (admins, managers…);
     * otherwise creates an "employee" login with a temporary password (emailed when mail is set up).
     *
     * @return array{user: User, created: bool, password: ?string, emailed: bool}
     */
    public static function provision(Employee $e, ?string $email = null): array
    {
        if ($e->user_id && $e->user) {
            return ['user' => $e->user, 'created' => false, 'password' => null, 'emailed' => false];
        }
        $email = Str::lower(trim((string) ($email ?: $e->email ?: $e->personal_email)));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Add the employee\'s work or personal email first — it becomes their sign-in.']);
        }
        $existing = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existing) {
            self::assertLinkable($existing, $e);
            $e->update(['user_id' => $existing->id]);

            return ['user' => $existing, 'created' => false, 'password' => null, 'emailed' => false];
        }
        $password = self::tempPassword();
        $user = DB::transaction(function () use ($e, $email, $password) {
            $user = User::query()->create(['name' => $e->name, 'email' => $email, 'password' => $password, 'role' => User::ROLE_EMPLOYEE, 'status' => 'active']);
            $e->update(['user_id' => $user->id]);

            return $user;
        });
        $emailed = false;
        if (DocumentMailer::mailConfigured()) {
            try {
                $company = app(\App\Http\Controllers\Accounting\PrintController::class)->company()['company_name'] ?: 'Prompt Aid';
                $url = url('/staff');
                $body = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#101012;line-height:1.6"><p>Hi '.e($e->preferred_name ?: $e->first_name ?: $e->name).',</p>'
                    .'<p>You can now see your payslips, apply for leave and submit timesheets and expense claims online.</p>'
                    .'<p><b>Sign in:</b> <a href="'.e($url).'">'.e($url).'</a><br><b>Email:</b> '.e($email).'<br><b>Temporary password:</b> '.e($password).'</p>'
                    .'<p>Please change your password after signing in.</p><p>Kind regards,<br>'.e($company).'</p></div>';
                Mail::send([], [], fn ($m) => $m->to($email)->subject('Your '.$company.' staff self-service login')->html($body));
                $emailed = true;
            } catch (\Throwable $ex) {
                report($ex);
            }
        }

        return ['user' => $user, 'created' => true, 'password' => $password, 'emailed' => $emailed];
    }

    public static function assertLinkable(User $u, ?Employee $e = null): void
    {
        if (in_array($u->role, self::NON_STAFF_ROLES, true)) {
            throw ValidationException::withMessages(['user_id' => $u->email.' is a '.str_replace('_', ' ', $u->role).' account on Prompt Aid, which can\'t sign in to /staff. Use a different (work) email for this employee.']);
        }
        $other = Employee::query()->where('user_id', $u->id)->when($e?->id, fn ($query, $id) => $query->whereKeyNot($id))->first();
        if ($other) {
            throw ValidationException::withMessages(['user_id' => $u->email.' is already linked to '.$other->name.' ('.$other->employee_number.').']);
        }
    }

    private static function tempPassword(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $p = '';
        for ($i = 0; $i < 10; $i++) {
            $p .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $p.random_int(2, 9);
    }

    // ---- Bank detail changes (need HR approval, to stop salary-redirection fraud) ----

    public const BANK_FIELDS = ['bank_name', 'bank_branch_code', 'bank_account_number', 'bank_account_type', 'bank_account_holder', 'bank_relationship'];

    public static function requestBankChange(Employee $e, array $d, ?string $proofPath, ?User $by): ChangeRequest
    {
        if (! $proofPath) {
            throw ValidationException::withMessages(['proof' => 'Attach a bank confirmation letter or a stamped statement.']);
        }
        if (! preg_match('/^\d{6,16}$/', preg_replace('/\s+/', '', (string) ($d['bank_account_number'] ?? '')))) {
            throw ValidationException::withMessages(['bank_account_number' => 'Enter the account number (digits only).']);
        }
        if (ChangeRequest::query()->where('employee_id', $e->id)->where('kind', 'banking')->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['bank_account_number' => 'You already have a bank change waiting for HR. Ask HR to decline it first if it was wrong.']);
        }
        $changes = array_intersect_key($d, array_flip(self::BANK_FIELDS));
        $changes['bank_account_number'] = preg_replace('/\s+/', '', (string) $changes['bank_account_number']);
        $r = ChangeRequest::query()->create(['employee_id' => $e->id, 'kind' => 'banking', 'changes' => $changes, 'attachment_path' => $proofPath,
            'status' => 'pending', 'requested_by' => $by?->id]);
        self::send(self::hrUsers()->reject(fn (User $u) => $u->id === $e->user_id)->values(), 'Bank details change: '.$e->name,
            'New account at '.($changes['bank_name'] ?? 'bank').' — check the confirmation letter before approving.', 'heroicon-o-credit-card', 'warning', self::url('approvals', ['tab' => 'bank']));

        return $r;
    }

    public static function decideChange(ChangeRequest $r, bool $approve, ?User $by, ?string $note = null): ChangeRequest
    {
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Already '.$r->status.'.']);
        }
        if (! self::isHr($by)) {
            throw ValidationException::withMessages(['status' => 'Only HR / payroll can approve bank detail changes.']);
        }
        if ($r->employee?->user_id === $by?->id && ! $by->isSuperAdmin()) {
            throw ValidationException::withMessages(['status' => 'You can\'t approve a change to your own bank details.']);
        }

        return DB::transaction(function () use ($r, $approve, $by, $note) {
            if ($approve) {
                $r->employee->update(array_intersect_key($r->changes, array_flip(self::BANK_FIELDS)) + ['payment_method' => 'eft']);
            }
            $r->update(['status' => $approve ? 'approved' : 'declined', 'decided_by' => $by?->id, 'decided_at' => now(), 'decision_note' => $note]);
            self::notifyEmployee($r->employee, $approve ? 'Bank details updated' : 'Bank details change declined',
                $approve ? 'Your salary will be paid into the new account from the next payroll.' : ($note ?: 'Please contact HR.'), $approve ? 'success' : 'danger', 'profile');

            return $r->fresh();
        });
    }
}
