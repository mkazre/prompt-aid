<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A disciplinary matter (Schedule 8 Code of Good Practice: Dismissal): charges, hearing, outcome, warning validity, appeal. Confidential. */
class DisciplinaryCase extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_disciplinary_cases';

    protected $guarded = ['id'];

    public const CATEGORIES = ['misconduct' => 'Misconduct', 'poor_performance' => 'Poor work performance', 'incapacity' => 'Incapacity (ill health / injury)',
        'absenteeism' => 'Absenteeism / late coming', 'other' => 'Other'];

    public const STATUSES = ['open' => 'Investigating', 'hearing' => 'Hearing set', 'outcome' => 'Outcome given', 'appeal' => 'On appeal', 'closed' => 'Closed'];

    public const COLORS = ['open' => 'warning', 'hearing' => 'warning', 'outcome' => 'info', 'appeal' => 'danger', 'closed' => 'gray'];

    public const OUTCOMES = ['counselling' => 'Counselling (no warning)', 'verbal_warning' => 'Verbal warning', 'written_warning' => 'Written warning',
        'final_written_warning' => 'Final written warning', 'demotion' => 'Demotion (as an alternative to dismissal)', 'dismissal' => 'Dismissal',
        'not_guilty' => 'Not guilty', 'withdrawn' => 'Charges withdrawn'];

    /** Outcomes that stay on file as a warning for a period. */
    public const WARNINGS = ['verbal_warning', 'written_warning', 'final_written_warning'];

    public const APPEAL_OUTCOMES = ['upheld' => 'Outcome upheld', 'varied' => 'Outcome changed', 'overturned' => 'Outcome overturned'];

    protected static function booted(): void
    {
        static::creating(function (self $c) {
            $c->reference ??= self::nextReference();
        });
    }

    protected function casts(): array
    {
        return ['incident_date' => \App\Casts\DateOnly::class, 'suspended' => 'boolean', 'suspended_from' => \App\Casts\DateOnly::class, 'hearing_at' => 'datetime',
            'notice_issued_at' => 'datetime', 'outcome_date' => \App\Casts\DateOnly::class, 'warning_expires_on' => \App\Casts\DateOnly::class,
            'appeal_lodged_on' => \App\Casts\DateOnly::class, 'acknowledged_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public static function nextReference(): string
    {
        $n = (int) self::query()->max('id') + 1;
        do {
            $ref = 'DC-'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT);
        } while (self::query()->where('reference', $ref)->exists());

        return $ref;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function isActiveWarning(?string $on = null): bool
    {
        $on ??= now()->toDateString();

        return in_array($this->outcome, self::WARNINGS, true) && $this->appeal_outcome !== 'overturned'
            && $this->warning_expires_on && $this->warning_expires_on->toDateString() >= $on;
    }

    /** The employee sees a case once a hearing notice or an outcome has been issued to them. */
    public function sharedWithEmployee(): bool
    {
        return (bool) $this->notice_issued_at || (bool) $this->outcome;
    }
}
