<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Someone applying for a vacancy (from /careers or captured by HR). ID number is encrypted; unsuccessful applicants are anonymised after the retention period (POPIA). */
class JobApplication extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_applications';

    protected $guarded = ['id'];

    public const STAGES = ['applied' => 'New', 'screening' => 'Screening', 'interview' => 'Interview', 'offer' => 'Offer', 'hired' => 'Hired',
        'rejected' => 'Not successful', 'withdrawn' => 'Withdrawn'];

    public const COLORS = ['applied' => 'info', 'screening' => 'warning', 'interview' => 'warning', 'offer' => 'primary', 'hired' => 'success',
        'rejected' => 'gray', 'withdrawn' => 'gray'];

    /** Stages that are still in play. */
    public const ACTIVE = ['applied', 'screening', 'interview', 'offer'];

    public const SOURCES = ['website' => 'Careers page', 'referral' => 'Referral', 'agency' => 'Recruitment agency', 'internal' => 'Internal',
        'walk_in' => 'Walk-in / CV drop', 'job_board' => 'Job board', 'other' => 'Other'];

    public const REJECTION_REASONS = ['Does not meet the minimum requirements', 'Other candidates better matched', 'Salary expectations',
        'Unsuccessful interview', 'Failed background / reference checks', 'Position filled', 'Position cancelled', 'Did not respond'];

    protected function casts(): array
    {
        return ['id_number' => 'encrypted', 'expected_salary' => 'float', 'offer_salary' => 'float', 'offer_start_date' => \App\Casts\DateOnly::class,
            'offer_sent_at' => 'datetime', 'offer_accepted_at' => 'datetime', 'popia_consent_at' => 'datetime', 'retain_until' => \App\Casts\DateOnly::class,
            'anonymised_at' => 'datetime', 'stage_changed_at' => 'datetime', 'has_disability' => 'boolean', 'rating' => 'integer'];
    }

    public function getNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class, 'vacancy_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class, 'application_id')->orderBy('scheduled_at');
    }
}
