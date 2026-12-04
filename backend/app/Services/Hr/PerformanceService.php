<?php

namespace App\Services\Hr;

use App\Models\Accounting\Employee;
use App\Models\Hr\Goal;
use App\Models\Hr\Review;
use App\Models\Hr\ReviewCycle;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Goals and performance reviews.
 *  Cycle: draft → open (reviews created) → calibration → closed.
 *  Review: self-assessment (optional) → manager review → HR calibration → completed → employee acknowledges.
 * Ratings are 1–5; a review's rating is the weighted average of its goal scores (or an overall score when there are no goals).
 */
class PerformanceService
{
    // ---------------------------------------------------------------- Goals

    /** Who may set / change an employee's goals: HR, or their manager. */
    public static function canManageGoals(Employee $e, ?User $u): bool
    {
        if (! $u) {
            return false;
        }
        if (EssAccess::isHr($u)) {
            return true;
        }
        $me = EssAccess::employee($u);

        return $me && $e->manager_id === $me->id;
    }

    public function saveGoal(array $d, ?Goal $goal, User $by): Goal
    {
        $e = $goal?->employee ?? Employee::query()->findOrFail($d['employee_id'] ?? 0);
        if (! self::canManageGoals($e, $by)) {
            throw ValidationException::withMessages(['title' => 'Only HR or '.$e->name.'\'s manager can set their goals.']);
        }
        $cycleId = array_key_exists('cycle_id', $d) ? ($d['cycle_id'] ?: null) : $goal?->cycle_id;
        if ($cycleId) {
            $cycle = ReviewCycle::query()->findOrFail($cycleId);
            if ($cycle->status === 'closed') {
                throw ValidationException::withMessages(['cycle_id' => 'That review cycle is closed.']);
            }
            $review = Review::query()->where('cycle_id', $cycleId)->where('employee_id', $e->id)->first();
            if ($review && in_array($review->status, ['calibration', 'completed'], true)) {
                throw ValidationException::withMessages(['cycle_id' => $e->name.'\'s review for this cycle has already been scored.']);
            }
        }
        $weight = round(max(0, min(100, (float) ($d['weight'] ?? $goal?->weight ?? 0))), 2);
        $others = Goal::query()->where('employee_id', $e->id)->where('cycle_id', $cycleId)->where('status', '!=', 'cancelled')
            ->when($goal, fn ($query) => $query->whereKeyNot($goal->id))->sum('weight');
        if ($cycleId && $others + $weight > 100.001) {
            throw ValidationException::withMessages(['weight' => 'The goals in this review would add up to '.rtrim(rtrim(number_format($others + $weight, 2), '0'), '.').'%; the total can\'t be more than 100%.']);
        }
        $data = ['title' => $d['title'] ?? $goal?->title, 'description' => $d['description'] ?? null, 'measure' => $d['measure'] ?? null, 'target' => $d['target'] ?? null,
            'weight' => $weight, 'due_date' => $d['due_date'] ?? null, 'cycle_id' => $cycleId, 'status' => $d['status'] ?? $goal?->status ?? 'active'];
        if ($goal) {
            $goal->update($data);

            return $goal;
        }
        $g = Goal::query()->create($data + ['employee_id' => $e->id, 'created_by' => $by->id, 'progress' => 0]);
        if ($e->user_id !== $by->id) {
            EssAccess::notifyEmployee($e, 'New goal: '.$g->title, 'Set by '.$by->name.'. See My workspace → Goals & reviews.', 'info', 'performance');
        }

        return $g;
    }

    /** The employee (or their manager / HR) updates progress. */
    public function updateProgress(Goal $g, int $progress, ?string $note, User $by): Goal
    {
        $me = EssAccess::employee($by);
        if (! (($me && $me->id === $g->employee_id) || self::canManageGoals($g->employee, $by))) {
            throw ValidationException::withMessages(['progress' => 'You can only update your own goals.']);
        }
        if (in_array($g->status, ['cancelled'], true)) {
            throw ValidationException::withMessages(['progress' => 'This goal was cancelled.']);
        }
        $g->update(['progress' => max(0, min(100, $progress)), 'progress_note' => $note]);

        return $g;
    }

    // ---------------------------------------------------------------- Cycles

    /** Opens the cycle for these employees: one review each (reviewer = their manager). Active goals not yet in a cycle join it. */
    public function launch(ReviewCycle $c, array $employeeIds, User $by): int
    {
        if ($c->status === 'closed') {
            throw ValidationException::withMessages(['employees' => 'This cycle is closed.']);
        }
        $emps = Employee::query()->whereIn('id', $employeeIds)->where('is_active', true)->get();
        if ($emps->isEmpty()) {
            throw ValidationException::withMessages(['employees' => 'Choose at least one active employee.']);
        }
        $n = 0;
        DB::transaction(function () use ($c, $emps, &$n) {
            foreach ($emps as $e) {
                if (Review::query()->where('cycle_id', $c->id)->where('employee_id', $e->id)->exists()) {
                    continue;
                }
                Review::query()->create(['cycle_id' => $c->id, 'employee_id' => $e->id, 'reviewer_id' => $e->manager_id, 'status' => $c->self_review ? 'self' : 'manager']);
                Goal::query()->where('employee_id', $e->id)->whereNull('cycle_id')->where('status', 'active')->update(['cycle_id' => $c->id]);
                $n++;
            }
            if ($c->status === 'draft') {
                $c->update(['status' => 'open']);
            }
        });
        foreach ($emps as $e) {
            if ($c->self_review) {
                EssAccess::notifyEmployee($e, $c->name.': your self-assessment', 'Score your goals'.($c->self_due ? ' by '.$c->self_due->format('j M Y') : '').'. My workspace → Goals & reviews.', 'warning', 'performance');
            } elseif ($e->manager?->user) {
                EssAccess::notifyUsers(collect([$e->manager->user]), $c->name.': review '.$e->name, 'My workspace → My team → Reviews.', 'team', ['tab' => 'reviews']);
            }
        }

        return $n;
    }

    public function setCycleStatus(ReviewCycle $c, string $status): ReviewCycle
    {
        if (! array_key_exists($status, ReviewCycle::STATUSES) || $status === 'draft') {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }
        $c->update(['status' => $status]);

        return $c;
    }

    // ---------------------------------------------------------------- Reviews

    /** @return Collection<int, Goal> the goals scored in this review */
    public function goalsFor(Review $r): Collection
    {
        return Goal::query()->where('employee_id', $r->employee_id)->where('cycle_id', $r->cycle_id)->where('status', '!=', 'cancelled')->orderBy('id')->get();
    }

    public function isReviewer(Review $r, ?User $u): bool
    {
        $me = EssAccess::employee($u);

        return $me && $r->reviewer_id === $me->id && $r->employee_id !== $me->id;
    }

    /**
     * Employee self-assessment.
     *
     * @param  array{scores?:array<int,array{score?:int|null,comment?:string|null}>, overall?:int|null, comments?:string|null}  $d
     */
    public function saveSelf(Review $r, array $d, bool $submit, User $by): Review
    {
        $me = EssAccess::employee($by);
        if (! $me || $me->id !== $r->employee_id) {
            throw ValidationException::withMessages(['comments' => 'This is not your review.']);
        }
        if ($r->status !== 'self' || $r->cycle->status === 'closed') {
            throw ValidationException::withMessages(['comments' => 'Your self-assessment has already been sent.']);
        }

        return DB::transaction(function () use ($r, $d, $submit) {
            $goals = $this->goalsFor($r);
            $this->storeScores($r, $goals, $d['scores'] ?? [], 'self');
            $rating = $goals->isNotEmpty() ? $this->weighted($r, $goals, 'self_score', $submit) : $this->overall($d['overall'] ?? null, $submit);
            $r->update(['self_comments' => $d['comments'] ?? null, 'self_rating' => $rating] + ($submit ? ['status' => 'manager', 'self_submitted_at' => now()] : []));
            if ($submit) {
                $mgr = $r->reviewer?->user;
                $mgr ? EssAccess::notifyUsers(collect([$mgr]), 'Self-assessment in: '.$r->employee->name, 'Ready for your review. My workspace → My team → Reviews.', 'team', ['tab' => 'reviews'])
                    : EssAccess::notifyUsers(EssAccess::hrUsers(), 'Self-assessment in: '.$r->employee->name, 'No manager is set, so HR completes the manager review.', 'hr_reviews');
            }

            return $r->fresh();
        });
    }

    /** Manager review (or HR when there is no manager). */
    public function saveManager(Review $r, array $d, bool $submit, User $by): Review
    {
        if (! ($this->isReviewer($r, $by) || EssAccess::isHr($by)) || EssAccess::employee($by)?->id === $r->employee_id) {
            throw ValidationException::withMessages(['comments' => 'Only '.$r->employee->name.'\'s manager or HR can complete this review.']);
        }
        if ($r->status !== 'manager' || $r->cycle->status === 'closed') {
            throw ValidationException::withMessages(['comments' => $r->status === 'self' ? 'Waiting for the self-assessment.' : 'The manager review has already been sent.']);
        }

        return DB::transaction(function () use ($r, $d, $submit) {
            $goals = $this->goalsFor($r);
            $this->storeScores($r, $goals, $d['scores'] ?? [], 'manager');
            $rating = $goals->isNotEmpty() ? $this->weighted($r, $goals, 'manager_score', $submit) : $this->overall($d['overall'] ?? null, $submit);
            $r->update(['manager_comments' => $d['comments'] ?? null, 'strengths' => $d['strengths'] ?? null, 'development' => $d['development'] ?? null,
                'manager_rating' => $rating] + ($submit ? ['status' => 'calibration', 'manager_submitted_at' => now()] : []));
            if ($submit) {
                EssAccess::notifyUsers(EssAccess::hrUsers(), 'Review ready for calibration: '.$r->employee->name, 'Manager rating '.ReviewCycle::ratingLabel($rating).'.', 'hr_reviews');
            }

            return $r->fresh();
        });
    }

    /** HR: skip the self-assessment (employee away, or didn't do it in time). */
    public function skipSelf(Review $r): Review
    {
        if ($r->status !== 'self') {
            throw ValidationException::withMessages(['status' => 'Not waiting for a self-assessment.']);
        }
        $r->update(['status' => 'manager']);

        return $r;
    }

    /** HR calibration: confirm (or adjust) the manager's rating and complete the review. */
    public function finalise(Review $r, ?float $finalRating, ?string $note, User $by): Review
    {
        if (! EssAccess::isHr($by)) {
            throw ValidationException::withMessages(['final_rating' => 'Only HR can finalise reviews.']);
        }
        if ($r->status !== 'calibration') {
            throw ValidationException::withMessages(['final_rating' => 'The manager review must be completed first.']);
        }
        $final = $finalRating !== null ? round($finalRating, 2) : $r->manager_rating;
        if ($final === null || $final < 1 || $final > 5) {
            throw ValidationException::withMessages(['final_rating' => 'Give a final rating between 1 and 5.']);
        }
        if ($r->manager_rating !== null && abs($final - $r->manager_rating) > 0.001 && ! trim((string) $note)) {
            throw ValidationException::withMessages(['calibration_note' => 'Say why the rating changed from the manager\'s '.ReviewCycle::ratingLabel($r->manager_rating).'.']);
        }
        $r->update(['final_rating' => $final, 'calibration_note' => $note, 'status' => 'completed', 'finalised_at' => now(), 'finalised_by' => $by->id]);
        EssAccess::notifyEmployee($r->employee, 'Your '.$r->cycle->name.' is complete', 'Rating: '.ReviewCycle::ratingLabel($final).'. Please read and acknowledge it.', 'success', 'performance');

        return $r;
    }

    /** HR: send a review back a step (e.g. to fix the manager scores). */
    public function reopen(Review $r, string $to, User $by): Review
    {
        if (! EssAccess::isHr($by) || ! in_array($to, ['self', 'manager'], true)) {
            throw ValidationException::withMessages(['status' => 'Not allowed.']);
        }
        if ($r->cycle->status === 'closed') {
            throw ValidationException::withMessages(['status' => 'The cycle is closed.']);
        }
        $r->update(['status' => $to, 'final_rating' => null, 'finalised_at' => null, 'finalised_by' => null, 'acknowledged_at' => null]
            + ($to === 'self' ? ['self_submitted_at' => null, 'manager_submitted_at' => null] : ['manager_submitted_at' => null]));

        return $r;
    }

    public function acknowledge(Review $r, ?string $comment, User $by): Review
    {
        $me = EssAccess::employee($by);
        if (! $me || $me->id !== $r->employee_id) {
            throw ValidationException::withMessages(['employee_comment' => 'This is not your review.']);
        }
        if ($r->status !== 'completed' || $r->acknowledged_at) {
            throw ValidationException::withMessages(['employee_comment' => 'Nothing to acknowledge.']);
        }
        $r->update(['acknowledged_at' => now(), 'employee_comment' => $comment]);

        return $r;
    }

    private function storeScores(Review $r, Collection $goals, array $scores, string $who): void
    {
        foreach ($goals as $g) {
            $in = $scores[$g->id] ?? null;
            if ($in === null) {
                continue;
            }
            $score = isset($in['score']) && $in['score'] !== '' && $in['score'] !== null ? (int) $in['score'] : null;
            if ($score !== null && ($score < 1 || $score > 5)) {
                throw ValidationException::withMessages(['scores' => 'Scores are from 1 to 5.']);
            }
            $r->scores()->updateOrCreate(['goal_id' => $g->id], [$who.'_score' => $score, $who.'_comment' => $in['comment'] ?? null]);
        }
    }

    private function weighted(Review $r, Collection $goals, string $field, bool $require): ?float
    {
        $scores = $r->scores()->get()->keyBy('goal_id');
        $sum = 0.0;
        $weights = 0.0;
        $plain = [];
        foreach ($goals as $g) {
            $s = $scores[$g->id]->{$field} ?? null;
            if ($s === null) {
                if ($require) {
                    throw ValidationException::withMessages(['scores' => 'Score every goal before sending ("'.$g->title.'" has no score).']);
                }

                continue;
            }
            $sum += $s * (float) $g->weight;
            $weights += (float) $g->weight;
            $plain[] = $s;
        }
        if (! $plain) {
            return null;
        }

        return round($weights > 0 ? $sum / $weights : array_sum($plain) / count($plain), 2);
    }

    private function overall(mixed $v, bool $require): ?float
    {
        if ($v === null || $v === '') {
            if ($require) {
                throw ValidationException::withMessages(['overall' => 'Give an overall rating.']);
            }

            return null;
        }
        $v = (int) $v;
        if ($v < 1 || $v > 5) {
            throw ValidationException::withMessages(['overall' => 'Ratings are from 1 to 5.']);
        }

        return (float) $v;
    }

    /** Final ratings in a cycle: 1–5 buckets. */
    public function distribution(ReviewCycle $c): array
    {
        $rows = Review::query()->where('cycle_id', $c->id)->where('status', 'completed')->pluck('final_rating');
        $out = array_fill_keys([1, 2, 3, 4, 5], 0);
        foreach ($rows as $r) {
            $out[(int) max(1, min(5, round((float) $r)))]++;
        }

        return ['buckets' => $out, 'completed' => $rows->count(), 'total' => Review::query()->where('cycle_id', $c->id)->count(),
            'average' => $rows->isEmpty() ? null : round($rows->avg(), 2)];
    }
}
