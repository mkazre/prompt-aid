<?php

namespace App\Services\Hr;

use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Models\Hr\DisciplinaryCase;
use App\Models\Hr\Grievance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Discipline (Schedule 8 of the LRA, Code of Good Practice: Dismissal) and grievances.
 *  Case: open (investigation) → hearing (notice issued to the employee) → outcome → [appeal] → closed.
 *  Warnings stay valid for a set period (default: verbal 3, written 6, final written 12 months).
 * Only people with "hr.cases" (or payroll) see cases; the employee sees their own once a notice or outcome is issued.
 */
class DisciplineService
{
    /** Hearing notices should give the employee reasonable time to prepare (at least 48 hours is the norm). */
    public const MIN_NOTICE_HOURS = 48;

    public function open(array $d, User $by): DisciplinaryCase
    {
        $e = Employee::query()->findOrFail($d['employee_id'] ?? 0);
        if (EssAccess::employee($by)?->id === $e->id) {
            throw ValidationException::withMessages(['employee_id' => 'You can\'t open a disciplinary case about yourself.']);
        }
        if (! empty($d['incident_date']) && Carbon::parse($d['incident_date'])->gt(now()->endOfDay())) {
            throw ValidationException::withMessages(['incident_date' => 'The incident date can\'t be in the future.']);
        }

        return DisciplinaryCase::query()->create(['employee_id' => $e->id, 'category' => $d['category'] ?? 'misconduct', 'offence' => $d['offence'],
            'incident_date' => $d['incident_date'] ?? null, 'description' => $d['description'] ?? null, 'reported_by' => $d['reported_by'] ?? null,
            'investigator' => $d['investigator'] ?? null, 'suspended' => (bool) ($d['suspended'] ?? false),
            'suspended_from' => ! empty($d['suspended']) ? ($d['suspended_from'] ?? now()->toDateString()) : null, 'status' => 'open', 'created_by' => $by->id]);
    }

    /** Sets the hearing and issues the notice (the employee sees it in My workspace and can print it). */
    public function scheduleHearing(DisciplinaryCase $c, array $d, User $by): DisciplinaryCase
    {
        if (in_array($c->status, ['outcome', 'appeal', 'closed'], true)) {
            throw ValidationException::withMessages(['hearing_at' => 'An outcome has already been given.']);
        }
        $at = Carbon::parse($d['hearing_at']);
        if ($at->lt(now()->addHours(self::MIN_NOTICE_HOURS)) && empty($d['short_notice_ok'])) {
            throw ValidationException::withMessages(['hearing_at' => 'Give at least 48 hours\' notice so the employee can prepare and arrange a representative (tick the box if they agreed to a shorter notice).']);
        }
        if (! trim((string) ($d['charges'] ?? $c->charges))) {
            throw ValidationException::withMessages(['charges' => 'Set out the charges so the employee knows what to answer.']);
        }
        $c->update(['hearing_at' => $at, 'hearing_location' => $d['hearing_location'] ?? null, 'chairperson' => $d['chairperson'] ?? null,
            'charges' => $d['charges'] ?? $c->charges, 'status' => 'hearing', 'notice_issued_at' => now()]);
        EssAccess::notifyEmployee($c->employee, 'Notice of a disciplinary hearing', 'On '.$at->format('D j M Y \a\t H:i').'. Open My workspace → HR matters to read the notice.', 'danger', 'cases');

        return $c;
    }

    /** Valid warnings on file for this employee (for progressive discipline). @return Collection<int, DisciplinaryCase> */
    public function activeWarnings(Employee $e, ?int $exceptCaseId = null, ?string $on = null): Collection
    {
        return DisciplinaryCase::query()->where('employee_id', $e->id)->whereIn('outcome', DisciplinaryCase::WARNINGS)
            ->when($exceptCaseId, fn ($query) => $query->whereKeyNot($exceptCaseId))->orderByDesc('outcome_date')->get()
            ->filter(fn ($c) => $c->isActiveWarning($on))->values();
    }

    public function warningExpiry(string $outcome, string $date): ?string
    {
        $s = AccountingSetting::current();
        $months = match ($outcome) {
            'verbal_warning' => (int) ($s->warning_verbal_months ?: 3),
            'written_warning' => (int) ($s->warning_written_months ?: 6),
            'final_written_warning' => (int) ($s->warning_final_months ?: 12),
            default => null,
        };

        return $months ? Carbon::parse($date)->addMonths($months)->toDateString() : null;
    }

    public function recordOutcome(DisciplinaryCase $c, array $d, User $by): DisciplinaryCase
    {
        if (in_array($c->status, ['closed'], true)) {
            throw ValidationException::withMessages(['outcome' => 'The case is closed.']);
        }
        $outcome = $d['outcome'] ?? null;
        if (! array_key_exists((string) $outcome, DisciplinaryCase::OUTCOMES)) {
            throw ValidationException::withMessages(['outcome' => 'Choose the outcome.']);
        }
        $date = $d['outcome_date'] ?? now()->toDateString();
        if (Carbon::parse($date)->gt(now()->endOfDay())) {
            throw ValidationException::withMessages(['outcome_date' => 'The outcome date can\'t be in the future.']);
        }
        if ($outcome === 'dismissal' && ! $c->notice_issued_at && $c->category !== 'incapacity') {
            throw ValidationException::withMessages(['outcome' => 'A dismissal needs a fair procedure: issue a hearing notice and hold the hearing first.']);
        }
        $expires = ! empty($d['warning_expires_on']) ? $d['warning_expires_on'] : $this->warningExpiry($outcome, $date);
        $c->update(['outcome' => $outcome, 'outcome_date' => $date, 'warning_expires_on' => in_array($outcome, DisciplinaryCase::WARNINGS, true) ? $expires : null,
            'outcome_notes' => $d['outcome_notes'] ?? null, 'status' => 'outcome', 'suspended' => false,
            'acknowledged_at' => null, 'employee_comment' => null]);
        if (in_array($outcome, ['not_guilty', 'withdrawn', 'counselling'], true)) {
            $c->update(['status' => 'closed', 'closed_at' => now()]);
        }
        EssAccess::notifyEmployee($c->employee, 'Outcome: '.DisciplinaryCase::OUTCOMES[$outcome], 'Case '.$c->reference.'. Read and acknowledge it in My workspace → HR matters. You may appeal within 5 working days.',
            in_array($outcome, ['not_guilty', 'withdrawn'], true) ? 'success' : 'danger', 'cases');

        return $c;
    }

    public function lodgeAppeal(DisciplinaryCase $c, string $date, ?string $notes): DisciplinaryCase
    {
        if ($c->status !== 'outcome' || ! $c->outcome) {
            throw ValidationException::withMessages(['appeal_lodged_on' => 'Only an outcome can be appealed.']);
        }
        $c->update(['appeal_lodged_on' => $date, 'appeal_notes' => $notes, 'status' => 'appeal']);

        return $c;
    }

    public function decideAppeal(DisciplinaryCase $c, string $result, ?string $newOutcome, ?string $notes): DisciplinaryCase
    {
        if ($c->status !== 'appeal') {
            throw ValidationException::withMessages(['appeal_outcome' => 'No appeal is open.']);
        }
        if (! array_key_exists($result, DisciplinaryCase::APPEAL_OUTCOMES)) {
            throw ValidationException::withMessages(['appeal_outcome' => 'Choose the appeal result.']);
        }
        $update = ['appeal_outcome' => $result, 'appeal_notes' => trim(($c->appeal_notes ? $c->appeal_notes."\n" : '').($notes ?? '')) ?: null, 'status' => 'closed', 'closed_at' => now()];
        if ($result === 'varied') {
            if (! $newOutcome || ! array_key_exists($newOutcome, DisciplinaryCase::OUTCOMES)) {
                throw ValidationException::withMessages(['new_outcome' => 'Choose the new outcome.']);
            }
            $update['outcome'] = $newOutcome;
            $update['warning_expires_on'] = in_array($newOutcome, DisciplinaryCase::WARNINGS, true) ? $this->warningExpiry($newOutcome, $c->outcome_date->toDateString()) : null;
        }
        if ($result === 'overturned') {
            $update['warning_expires_on'] = null;
        }
        $c->update($update);
        EssAccess::notifyEmployee($c->employee, 'Appeal decided: '.DisciplinaryCase::APPEAL_OUTCOMES[$result], 'Case '.$c->reference.'. See My workspace → HR matters.', 'info', 'cases');

        return $c;
    }

    public function close(DisciplinaryCase $c): DisciplinaryCase
    {
        $c->update(['status' => 'closed', 'closed_at' => now(), 'suspended' => false]);

        return $c;
    }

    public function acknowledge(DisciplinaryCase $c, ?string $comment, User $by): DisciplinaryCase
    {
        $me = EssAccess::employee($by);
        if (! $me || $me->id !== $c->employee_id || ! $c->outcome) {
            throw ValidationException::withMessages(['employee_comment' => 'Nothing to acknowledge.']);
        }
        if ($c->acknowledged_at) {
            throw ValidationException::withMessages(['employee_comment' => 'Already acknowledged.']);
        }
        $c->update(['acknowledged_at' => now(), 'employee_comment' => $comment]);

        return $c;
    }

    // ---------------------------------------------------------------- Grievances

    public static function caseHandlers(): Collection
    {
        return User::query()->where('status', 'active')->whereNotIn('role', EssAccess::NON_STAFF_ROLES)->get()
            ->filter(fn (User $u) => $u->hasPermission('hr.cases') || $u->hasPermission('payroll.manage'))->values();
    }

    public function lodgeGrievance(Employee $e, array $d, User $by): Grievance
    {
        if (! trim((string) ($d['subject'] ?? '')) || ! trim((string) ($d['description'] ?? ''))) {
            throw ValidationException::withMessages(['description' => 'Describe what happened.']);
        }
        if (! empty($d['against_employee_id']) && (int) $d['against_employee_id'] === $e->id) {
            throw ValidationException::withMessages(['against_employee_id' => 'Choose someone else, or leave it blank.']);
        }
        $g = Grievance::query()->create(['employee_id' => $e->id, 'category' => $d['category'] ?? 'other', 'subject' => $d['subject'], 'description' => $d['description'],
            'against_employee_id' => $d['against_employee_id'] ?? null, 'desired_outcome' => $d['desired_outcome'] ?? null, 'status' => 'lodged']);
        // Never route a grievance to the person it is about.
        $against = $g->against?->user_id;
        EssAccess::notifyUsers(self::caseHandlers()->reject(fn ($u) => $u->id === $by->id || $u->id === $against), 'Grievance lodged: '.$g->reference,
            Grievance::CATEGORIES[$g->category] ?? $g->category, 'hr_grievances', [], 'warning', 'heroicon-o-megaphone');

        return $g;
    }

    public function updateGrievance(Grievance $g, string $status, ?string $resolution, User $by): Grievance
    {
        if (! array_key_exists($status, Grievance::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }
        if ($status === 'resolved' && ! trim((string) $resolution)) {
            throw ValidationException::withMessages(['resolution' => 'Record how it was resolved.']);
        }
        if ($g->against?->user_id === $by->id) {
            throw ValidationException::withMessages(['status' => 'This grievance is about you, so someone else must handle it.']);
        }
        $g->update(['status' => $status, 'resolution' => $resolution ?? $g->resolution, 'handled_by' => $by->id,
            'resolved_at' => in_array($status, ['resolved', 'withdrawn'], true) ? now() : null]);
        EssAccess::notifyEmployee($g->employee, 'Your grievance '.$g->reference.': '.Grievance::STATUSES[$status], $status === 'resolved' ? 'See the outcome in My workspace → HR matters.' : '', 'info', 'cases');

        return $g;
    }

    public function withdrawGrievance(Grievance $g, User $by): Grievance
    {
        $me = EssAccess::employee($by);
        if (! $me || $me->id !== $g->employee_id || ! in_array($g->status, ['lodged', 'investigating'], true)) {
            throw ValidationException::withMessages(['status' => 'This grievance can\'t be withdrawn.']);
        }
        $g->update(['status' => 'withdrawn', 'resolved_at' => now()]);

        return $g;
    }
}
