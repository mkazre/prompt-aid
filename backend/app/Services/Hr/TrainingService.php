<?php

namespace App\Services\Hr;

use App\Models\Accounting\Employee;
use App\Models\Hr\Course;
use App\Models\Hr\TrainingRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Training records, certificates that expire, the mandatory-training compliance matrix and the training spend / hours
 * used for the Workplace Skills Plan and Annual Training Report (ATR).
 */
class TrainingService
{
    public const FILE_DIR = 'hr-training';

    public const EXPIRING_DAYS = 60;

    /** HR books / records one course for several people. */
    public function record(array $employeeIds, Course $course, array $d, User $by): int
    {
        $emps = Employee::query()->whereIn('id', $employeeIds)->get();
        if ($emps->isEmpty()) {
            throw ValidationException::withMessages(['employee_ids' => 'Choose at least one employee.']);
        }
        $status = $d['status'] ?? 'planned';
        if ($status === 'completed' && empty($d['completed_on'])) {
            throw ValidationException::withMessages(['completed_on' => 'Enter the date it was completed.']);
        }
        DB::transaction(function () use ($emps, $course, $d, $status, $by) {
            foreach ($emps as $e) {
                $r = new TrainingRecord(['employee_id' => $e->id, 'course_id' => $course->id, 'created_by' => $by->id, 'verified_at' => now(), 'verified_by' => $by->id]);
                $this->apply($r, $course, $d + ['status' => $status]);
                $r->save();
            }
        });
        foreach ($emps as $e) {
            if ($status === 'planned') {
                EssAccess::notifyEmployee($e, 'Training booked: '.$course->name, ($d['start_date'] ?? null) ? 'On '.Carbon::parse($d['start_date'])->format('D j M Y').'.' : 'See My workspace → Training.', 'info', 'training');
            }
        }

        return $emps->count();
    }

    public function update(TrainingRecord $r, array $d): TrainingRecord
    {
        if (($d['status'] ?? $r->status) === 'completed' && empty($d['completed_on'] ?? $r->completed_on)) {
            throw ValidationException::withMessages(['completed_on' => 'Enter the date it was completed.']);
        }
        $this->apply($r, $r->course, $d);
        $r->save();

        return $r;
    }

    private function apply(TrainingRecord $r, Course $course, array $d): void
    {
        foreach (['status', 'start_date', 'completed_on', 'score', 'notes'] as $f) {
            if (array_key_exists($f, $d)) {
                $r->{$f} = $d[$f] === '' ? null : $d[$f];
            }
        }
        $r->cost = array_key_exists('cost', $d) && $d['cost'] !== null && $d['cost'] !== '' ? round((float) $d['cost'], 2) : ($r->cost ?? $course->cost_per_person);
        if (array_key_exists('certificate_path', $d) && $d['certificate_path']) {
            if ($r->certificate_path && $r->certificate_path !== $d['certificate_path']) {
                Storage::disk('local')->delete($r->certificate_path);
            }
            $r->certificate_path = $d['certificate_path'];
            $r->certificate_name = $d['certificate_name'] ?? basename($d['certificate_path']);
        }
        // Expiry: given, else completion date + the course's validity.
        if (array_key_exists('expires_on', $d) && $d['expires_on']) {
            $r->expires_on = $d['expires_on'];
        } elseif ($r->status === 'completed' && $r->completed_on && $course->validity_months) {
            $r->expires_on = Carbon::parse($r->completed_on)->addMonths($course->validity_months)->toDateString();
        } elseif ($r->status !== 'completed') {
            $r->expires_on = null;
        }
        if ($r->completed_on && Carbon::parse($r->completed_on)->gt(now()->endOfDay())) {
            throw ValidationException::withMessages(['completed_on' => 'The completion date can\'t be in the future.']);
        }
    }

    /** An employee adds a certificate from outside training; HR verifies it. */
    public function selfReport(Employee $e, array $d, string $storedFile, ?string $fileName, User $by): TrainingRecord
    {
        $course = Course::query()->where('is_active', true)->findOrFail($d['course_id'] ?? 0);
        $r = new TrainingRecord(['employee_id' => $e->id, 'course_id' => $course->id, 'self_reported' => true, 'created_by' => $by->id, 'cost' => 0]);
        $this->apply($r, $course, ['status' => 'completed', 'completed_on' => $d['completed_on'] ?? null, 'expires_on' => $d['expires_on'] ?? null,
            'notes' => $d['notes'] ?? null, 'certificate_path' => $storedFile, 'certificate_name' => $fileName, 'cost' => 0]);
        if (! $r->completed_on) {
            throw ValidationException::withMessages(['completed_on' => 'Enter the date on the certificate.']);
        }
        $r->save();
        EssAccess::notifyUsers(EssAccess::hrUsers()->reject(fn ($u) => $u->id === $by->id), 'Certificate to verify: '.$e->name, $course->name, 'hr_training',
            [], 'info', 'heroicon-o-academic-cap');

        return $r;
    }

    public function verify(TrainingRecord $r, User $by): TrainingRecord
    {
        $r->update(['verified_at' => now(), 'verified_by' => $by->id]);
        EssAccess::notifyEmployee($r->employee, 'Certificate verified: '.$r->course->name, 'HR has checked your certificate.', 'success', 'training');

        return $r;
    }

    /** Mandatory courses that apply to an employee (everyone, or their department). @return Collection<int, Course> */
    public function mandatoryFor(Employee $e): Collection
    {
        return Course::query()->where('is_active', true)->where('is_mandatory', true)
            ->where(fn ($query) => $query->whereNull('department_id')->orWhere('department_id', $e->department_id))->orderBy('name')->get();
    }

    /** Status of one course for one person: ok | expiring | expired | missing | booked. Uses the latest completed record. */
    public function statusFor(Employee $e, Course $c, ?Collection $records = null, ?string $asOf = null): array
    {
        $asOf = Carbon::parse($asOf ?? now())->startOfDay();
        $records ??= TrainingRecord::query()->where('employee_id', $e->id)->where('course_id', $c->id)->get();
        $records = $records->where('course_id', $c->id)->where('employee_id', $e->id);
        $done = $records->where('status', 'completed')->sortByDesc(fn ($r) => $r->completed_on?->toDateString())->first();
        $booked = $records->whereIn('status', ['planned', 'in_progress'])->first();
        if (! $done) {
            return ['status' => $booked ? 'booked' : 'missing', 'record' => $booked];
        }
        if ($done->expires_on && $done->expires_on->lt($asOf)) {
            return ['status' => $booked ? 'booked' : 'expired', 'record' => $done];
        }
        if ($done->expires_on && $done->expires_on->lte($asOf->copy()->addDays(self::EXPIRING_DAYS))) {
            return ['status' => 'expiring', 'record' => $done];
        }

        return ['status' => 'ok', 'record' => $done];
    }

    /** Mandatory training compliance for all active staff. */
    public function matrix(?string $asOf = null): array
    {
        $courses = Course::query()->where('is_active', true)->where('is_mandatory', true)->orderBy('name')->get();
        $emps = Employee::query()->where('is_active', true)->with('department')->orderBy('name')->get();
        $records = TrainingRecord::query()->whereIn('course_id', $courses->pluck('id'))->whereIn('employee_id', $emps->pluck('id'))->get();
        $rows = [];
        $totals = ['ok' => 0, 'expiring' => 0, 'expired' => 0, 'missing' => 0, 'booked' => 0];
        foreach ($emps as $e) {
            $cells = [];
            foreach ($courses as $c) {
                if ($c->department_id && $c->department_id !== $e->department_id) {
                    $cells[$c->id] = null; // not required

                    continue;
                }
                $s = $this->statusFor($e, $c, $records, $asOf);
                $cells[$c->id] = $s;
                $totals[$s['status']]++;
            }
            $rows[] = ['employee' => $e, 'cells' => $cells];
        }
        $required = array_sum($totals);

        return ['courses' => $courses, 'rows' => $rows, 'totals' => $totals,
            'compliance' => $required ? round(($totals['ok'] + $totals['expiring']) / $required * 100, 1) : 100.0];
    }

    /** Completed training in a period: hours and spend, by course and by demographic (ATR). */
    public function summary(string $from, string $to): array
    {
        $recs = TrainingRecord::query()->with(['course', 'employee.position'])->where('status', 'completed')
            ->whereDate('completed_on', '>=', $from)->whereDate('completed_on', '<=', $to)->get();
        $byCourse = $recs->groupBy('course_id')->map(fn ($g) => ['course' => $g->first()->course->name, 'people' => $g->pluck('employee_id')->unique()->count(),
            'hours' => round($g->sum(fn ($r) => (float) $r->course->duration_hours), 1), 'cost' => round($g->sum('cost'), 2)])->sortByDesc('people')->values()->all();
        $byGroup = $recs->groupBy(fn ($r) => (\App\Models\Accounting\Employee::RACES[$r->employee?->race] ?? 'Not captured').' '.strtolower(\App\Models\Accounting\Employee::GENDERS[$r->employee?->gender] ?? ''))
            ->map(fn ($g, $k) => ['group' => trim($k), 'people' => $g->pluck('employee_id')->unique()->count(), 'cost' => round($g->sum('cost'), 2)])->sortKeys()->values()->all();

        return ['records' => $recs, 'people' => $recs->pluck('employee_id')->unique()->count(), 'hours' => round($recs->sum(fn ($r) => (float) $r->course->duration_hours), 1),
            'cost' => round($recs->sum('cost'), 2), 'by_course' => $byCourse, 'by_group' => $byGroup];
    }

    /** Completed certificates expiring within N days (or already expired and not renewed). */
    public function expiring(int $days = self::EXPIRING_DAYS): Collection
    {
        $limit = now()->addDays($days)->toDateString();

        return TrainingRecord::query()->with(['employee', 'course'])->where('status', 'completed')->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', $limit)->whereHas('employee', fn ($query) => $query->where('is_active', true))
            ->get()
            // ignore a certificate that has since been renewed
            ->reject(fn ($r) => TrainingRecord::query()->where('employee_id', $r->employee_id)->where('course_id', $r->course_id)->where('status', 'completed')
                ->whereDate('completed_on', '>', $r->completed_on->toDateString())->exists())
            ->sortBy(fn ($r) => $r->expires_on->toDateString())->values();
    }
}
