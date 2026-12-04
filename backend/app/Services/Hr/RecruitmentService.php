<?php

namespace App\Services\Hr;

use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Models\Hr\ChecklistTemplate;
use App\Models\Hr\Interview;
use App\Models\Hr\JobApplication;
use App\Models\Hr\Vacancy;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Hiring: applications (from /careers or captured by HR), the pipeline (new → screening → interview → offer → hired),
 * interviews and feedback, offers, hiring into an employee record (with onboarding), and POPIA clean-up of
 * unsuccessful applicants' personal information after the retention period.
 */
class RecruitmentService
{
    public const CV_DIR = 'hr-cvs';

    public const CV_TYPES = ['pdf', 'doc', 'docx'];

    /** Staff who handle recruitment (hr.recruit, HR, payroll), plus the vacancy's hiring manager. */
    public static function recruiters(?Vacancy $v = null): Collection
    {
        $users = User::query()->where('status', 'active')->whereNotIn('role', EssAccess::NON_STAFF_ROLES)->get()
            ->filter(fn (User $u) => $u->hasPermission('hr.recruit') || EssAccess::isHr($u))->values();
        $hm = $v?->hiringManager?->user;
        if ($hm && $hm->status === 'active') {
            $users = $users->push($hm)->unique('id')->values();
        }

        return $users;
    }

    /** A public application from /careers (validated by the controller). Returns [application, created]. */
    public function applyOnline(Vacancy $v, array $d, ?UploadedFile $cv): array
    {
        if (! $v->isAcceptingApplications()) {
            throw ValidationException::withMessages(['vacancy' => 'This vacancy is no longer taking applications.']);
        }
        $email = Str::lower(trim($d['email']));
        $existing = JobApplication::query()->where('vacancy_id', $v->id)->whereRaw('LOWER(email) = ?', [$email])->whereNull('anonymised_at')->first();
        if ($existing && in_array($existing->stage, JobApplication::ACTIVE, true)) {
            // Applying twice updates the CV and details instead of creating a duplicate.
            $this->fill($existing, $d, $cv);
            $existing->save();

            return [$existing, false];
        }
        $a = new JobApplication(['vacancy_id' => $v->id, 'source' => 'website', 'stage' => 'applied', 'popia_consent_at' => now(), 'stage_changed_at' => now()]);
        $this->fill($a, array_merge($d, ['email' => $email]), $cv);
        $a->save();
        EssAccess::notifyUsers(self::recruiters($v), 'New application: '.$v->title, $a->name.' applied through the careers page.', 'hr_applicants',
            ['filters' => ['vacancy_id' => ['value' => $v->id]]], 'info', 'heroicon-o-user-plus');

        return [$a, true];
    }

    /** HR captures an applicant (CV received by email, referral, agency…). */
    public function capture(Vacancy $v, array $d, ?string $storedCvPath, ?User $by): JobApplication
    {
        $email = Str::lower(trim((string) ($d['email'] ?? '')));
        if ($email !== '' && JobApplication::query()->where('vacancy_id', $v->id)->whereRaw('LOWER(email) = ?', [$email])->whereIn('stage', JobApplication::ACTIVE)->exists()) {
            throw ValidationException::withMessages(['email' => 'This person has already applied for this vacancy.']);
        }
        $a = new JobApplication(['vacancy_id' => $v->id, 'stage' => 'applied', 'created_by' => $by?->id, 'stage_changed_at' => now(),
            'popia_consent_at' => ! empty($d['popia_consent']) ? now() : null]);
        $this->fill($a, array_merge($d, ['email' => $email]), null);
        $a->source = $d['source'] ?? 'other';
        $a->referred_by = $d['referred_by'] ?? null;
        if ($storedCvPath) {
            $a->cv_path = $storedCvPath;
            $a->cv_name = $d['cv_name'] ?? basename($storedCvPath);
        }
        $a->save();

        return $a;
    }

    private function fill(JobApplication $a, array $d, ?UploadedFile $cv): void
    {
        foreach (['first_name', 'last_name', 'email', 'phone', 'location', 'current_employer', 'current_title', 'notice_period', 'cover_letter', 'gender', 'race'] as $f) {
            if (array_key_exists($f, $d)) {
                $a->{$f} = is_string($d[$f]) ? trim($d[$f]) ?: null : $d[$f];
            }
        }
        if (array_key_exists('expected_salary', $d)) {
            $a->expected_salary = $d['expected_salary'] !== null && $d['expected_salary'] !== '' ? round((float) $d['expected_salary'], 2) : null;
        }
        if (array_key_exists('id_number', $d)) {
            $a->id_number = $d['id_number'] ?: null;
        }
        if (array_key_exists('has_disability', $d)) {
            $a->has_disability = (bool) $d['has_disability'];
        }
        if ($cv) {
            $ext = strtolower($cv->getClientOriginalExtension() ?: 'pdf');
            if (! in_array($ext, self::CV_TYPES, true)) {
                throw ValidationException::withMessages(['cv' => 'Upload your CV as a PDF or Word document.']);
            }
            $old = $a->cv_path;
            $a->cv_path = $cv->storeAs(self::CV_DIR, Str::uuid().'.'.$ext, 'local');
            $a->cv_name = Str::limit($cv->getClientOriginalName(), 180, '');
            if ($old && $old !== $a->cv_path) {
                Storage::disk('local')->delete($old);
            }
        }
    }

    public function moveTo(JobApplication $a, string $stage, ?User $by, ?string $note = null): JobApplication
    {
        if (! array_key_exists($stage, JobApplication::STAGES) || in_array($stage, ['hired'], true)) {
            throw ValidationException::withMessages(['stage' => 'Use "Hire" to hire someone.']);
        }
        if ($a->stage === 'hired') {
            throw ValidationException::withMessages(['stage' => $a->name.' has already been hired.']);
        }
        if ($a->anonymised_at) {
            throw ValidationException::withMessages(['stage' => 'This application was anonymised under POPIA and can no longer be changed.']);
        }
        $a->stage = $stage;
        $a->stage_changed_at = now();
        $a->retain_until = in_array($stage, ['rejected', 'withdrawn'], true) ? $this->retainUntil() : null;
        if ($note) {
            $a->notes = trim(($a->notes ? $a->notes."\n" : '').now()->format('Y-m-d').' · '.($by?->name ?? 'HR').': '.$note);
        }
        $a->save();

        return $a;
    }

    public function reject(JobApplication $a, string $reason, ?User $by): JobApplication
    {
        $a->rejection_reason = Str::limit($reason, 250, '');

        return $this->moveTo($a, 'rejected', $by);
    }

    public function retainUntil(): string
    {
        return now()->addMonths(max(1, (int) (AccountingSetting::current()->applicant_retention_months ?: 12)))->toDateString();
    }

    public function scheduleInterview(JobApplication $a, array $d, ?User $by): Interview
    {
        if (! in_array($a->stage, JobApplication::ACTIVE, true)) {
            throw ValidationException::withMessages(['scheduled_at' => 'This application is closed.']);
        }
        $i = $a->interviews()->create(['scheduled_at' => Carbon::parse($d['scheduled_at']), 'duration_min' => (int) ($d['duration_min'] ?? 60),
            'kind' => $d['kind'] ?? 'in_person', 'location' => $d['location'] ?? null, 'interviewer_id' => $d['interviewer_id'] ?? null,
            'panel' => $d['panel'] ?? null, 'status' => 'scheduled', 'created_by' => $by?->id]);
        if (in_array($a->stage, ['applied', 'screening'], true)) {
            $this->moveTo($a, 'interview', $by);
        }
        if ($i->interviewer && $i->interviewer->id !== $by?->id) {
            EssAccess::notifyUsers(collect([$i->interviewer]), 'Interview: '.$a->name, $a->vacancy->title.' · '.$i->scheduled_at->format('D j M H:i')
                .' · '.Interview::KINDS[$i->kind], 'team', ['tab' => 'interviews'], 'info', 'heroicon-o-calendar');
        }

        return $i;
    }

    /** Interview result: by the interviewer (My team) or recruitment staff. */
    public function recordFeedback(Interview $i, array $d, User $by): Interview
    {
        if (! $this->canGiveFeedback($i, $by)) {
            throw ValidationException::withMessages(['feedback' => 'Only the interviewer or recruitment staff can record this interview.']);
        }
        $status = $d['status'] ?? 'done';
        if ($status === 'done' && (empty($d['score']) || empty($d['recommendation']))) {
            throw ValidationException::withMessages(['score' => 'Give a score and a recommendation.']);
        }
        $i->update(['status' => $status, 'score' => $status === 'done' ? (int) $d['score'] : null, 'recommendation' => $status === 'done' ? $d['recommendation'] : null,
            'feedback' => $d['feedback'] ?? null]);
        if ($i->interviewer_id === $by->id) {
            EssAccess::notifyUsers(self::recruiters()->reject(fn ($u) => $u->id === $by->id), 'Interview feedback: '.$i->application->name,
                $by->name.': '.(Interview::RECOMMENDATIONS[$i->recommendation] ?? Interview::STATUSES[$status]), 'hr_applicants', [], 'info', 'heroicon-o-chat-bubble-left-ellipsis');
        }

        return $i;
    }

    public function canGiveFeedback(Interview $i, User $u): bool
    {
        return $i->interviewer_id === $u->id || $u->hasPermission('hr.recruit') || EssAccess::isHr($u);
    }

    public function makeOffer(JobApplication $a, array $d, ?User $by): JobApplication
    {
        if (! in_array($a->stage, JobApplication::ACTIVE, true)) {
            throw ValidationException::withMessages(['offer_salary' => 'This application is closed.']);
        }
        if ((float) ($d['offer_salary'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['offer_salary' => 'Enter the salary offered.']);
        }
        $a->fill(['offer_salary' => round((float) $d['offer_salary'], 2), 'offer_start_date' => $d['offer_start_date'], 'offer_sent_at' => now()]);
        $a->stage = 'offer';
        $a->stage_changed_at = now();
        $a->save();

        return $a;
    }

    public function offerAccepted(JobApplication $a, ?User $by): JobApplication
    {
        if ($a->stage !== 'offer') {
            throw ValidationException::withMessages(['stage' => 'Make an offer first.']);
        }
        $a->update(['offer_accepted_at' => now()]);
        $payroll = User::query()->where('status', 'active')->whereNotIn('role', EssAccess::NON_STAFF_ROLES)->get()->filter(fn ($u) => $u->hasPermission('payroll.manage'))
            ->reject(fn ($u) => $u->id === $by?->id)->values();
        EssAccess::notifyUsers($payroll, 'Offer accepted: '.$a->name, $a->vacancy->title.' · starts '.($a->offer_start_date?->format('j M Y') ?? 'tbc').'. Hire them to create the employee record.',
            'hr_applicants', [], 'success', 'heroicon-o-hand-thumb-up');

        return $a;
    }

    /**
     * Hire: creates the employee record from the application (payroll permission), links it, closes the vacancy when all
     * openings are filled and starts onboarding. Other open applicants are left for HR to close with a reason.
     *
     * @param  array{employee_number?:string,start_date:string,basic_salary?:float,pay_frequency?:string,template_id?:int|null,manager_id?:int|null}  $d
     */
    public function hire(JobApplication $a, array $d, User $by): Employee
    {
        if ($a->stage === 'hired' || $a->employee_id) {
            throw ValidationException::withMessages(['stage' => $a->name.' has already been hired.']);
        }
        if (! in_array($a->stage, JobApplication::ACTIVE, true)) {
            throw ValidationException::withMessages(['stage' => 'Re-open the application before hiring.']);
        }
        if (! $by->hasPermission('payroll.manage')) {
            throw ValidationException::withMessages(['stage' => 'Creating the employee record needs payroll access (salary details).']);
        }
        $number = trim((string) ($d['employee_number'] ?? '')) ?: 'E'.str_pad((string) ((int) Employee::query()->max('id') + 1), 3, '0', STR_PAD_LEFT);
        if (Employee::query()->where('employee_number', $number)->exists()) {
            throw ValidationException::withMessages(['employee_number' => 'Employee number '.$number.' is already used.']);
        }
        $v = $a->vacancy;

        return DB::transaction(function () use ($a, $d, $by, $number, $v) {
            $id = $a->id_number;
            $e = Employee::query()->create(array_filter([
                'employee_number' => $number, 'first_name' => $a->first_name, 'last_name' => $a->last_name, 'name' => $a->name,
                'email' => $a->email, 'phone' => $a->phone, 'id_number' => $id ?: null, 'date_of_birth' => Employee::validSaId($id) ? Employee::birthDateFromId($id) : null,
                'gender' => $a->gender, 'race' => $a->race, 'has_disability' => $a->has_disability,
                'start_date' => $d['start_date'], 'job_title' => $v->title, 'position_id' => $v->position_id, 'department_id' => $v->department_id,
                'manager_id' => $d['manager_id'] ?? $v->hiring_manager_id, 'employment_type' => $v->employment_type,
                'pay_frequency' => $d['pay_frequency'] ?? 'monthly', 'pay_basis' => 'salary',
                'basic_salary' => round((float) ($d['basic_salary'] ?? $a->offer_salary ?? 0), 2),
                'probation_end' => Carbon::parse($d['start_date'])->addMonths(3)->subDay()->toDateString(),
                'is_active' => true,
            ], fn ($x) => $x !== null));
            $a->update(['employee_id' => $e->id, 'stage' => 'hired', 'stage_changed_at' => now(), 'offer_accepted_at' => $a->offer_accepted_at ?? now(), 'retain_until' => null]);
            if ($v->applications()->where('stage', 'hired')->count() >= max(1, (int) $v->openings) && in_array($v->status, ['open', 'on_hold'], true)) {
                $v->update(['status' => 'filled']);
            }
            // Keep the CV with the employee's documents.
            if ($a->cv_path && Storage::disk('local')->exists($a->cv_path)) {
                $e->documents()->create(['category' => 'other', 'title' => 'CV (application '.$v->reference.')', 'path' => $a->cv_path,
                    'original_name' => $a->cv_name, 'uploaded_by' => $by->id]);
            }
            $templateId = array_key_exists('template_id', $d) ? $d['template_id'] : ChecklistTemplate::defaultFor('onboarding', $e->department_id)?->id;
            if ($templateId) {
                app(OnboardingService::class)->start($e, ChecklistTemplate::query()->findOrFail($templateId), $d['start_date'], $by);
            }

            return $e;
        });
    }

    /** POPIA: remove the personal information of unsuccessful / withdrawn applicants once the retention period has passed. */
    public function purgeExpired(): int
    {
        $n = 0;
        JobApplication::query()->whereIn('stage', ['rejected', 'withdrawn'])->whereNull('anonymised_at')->whereNotNull('retain_until')
            ->whereDate('retain_until', '<', now()->toDateString())->orderBy('id')->chunkById(100, function ($rows) use (&$n) {
                foreach ($rows as $a) {
                    $this->anonymise($a);
                    $n++;
                }
            });

        return $n;
    }

    public function anonymise(JobApplication $a): void
    {
        if ($a->cv_path && ! $a->employee_id) {
            Storage::disk('local')->delete($a->cv_path);
        }
        $a->interviews()->update(['feedback' => null]);
        $a->forceFill(['first_name' => 'Removed', 'last_name' => '(POPIA)', 'email' => 'removed-'.$a->id.'@invalid', 'phone' => null, 'id_number' => null,
            'location' => null, 'current_employer' => null, 'current_title' => null, 'expected_salary' => null, 'notice_period' => null,
            'cover_letter' => null, 'notes' => null, 'cv_path' => null, 'cv_name' => null, 'referred_by' => null, 'anonymised_at' => now()])->save();
    }

    /** Hiring pipeline numbers for a period (applications received in it). */
    public function funnel(string $from, string $to): array
    {
        $apps = JobApplication::query()->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)->get(['id', 'stage', 'source', 'created_at', 'stage_changed_at', 'vacancy_id']);
        $reached = fn (array $stages) => $apps->filter(fn ($a) => in_array($a->stage, $stages, true))->count();
        $interviewed = \App\Models\Hr\Interview::query()->whereIn('application_id', $apps->pluck('id'))->distinct('application_id')->count('application_id');
        $hired = $apps->where('stage', 'hired');
        $days = $hired->map(fn ($a) => $a->created_at->diffInDays($a->stage_changed_at ?? $a->created_at))->filter(fn ($x) => $x !== null);

        return [
            'applications' => $apps->count(),
            'interviewed' => max($interviewed, $reached(['interview', 'offer', 'hired'])),
            'offers' => $reached(['offer', 'hired']),
            'hired' => $hired->count(),
            'rejected' => $reached(['rejected']),
            'withdrawn' => $reached(['withdrawn']),
            'days_to_hire' => $days->isEmpty() ? null : round($days->avg(), 1),
            'by_source' => $apps->groupBy('source')->map(fn ($g, $s) => ['source' => JobApplication::SOURCES[$s] ?? $s, 'applications' => $g->count(),
                'hired' => $g->where('stage', 'hired')->count()])->values()->all(),
        ];
    }
}
