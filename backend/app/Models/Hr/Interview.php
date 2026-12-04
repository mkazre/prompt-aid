<?php

namespace App\Models\Hr;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Interview extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_interviews';

    protected $guarded = ['id'];

    public const KINDS = ['in_person' => 'In person', 'video' => 'Video call', 'phone' => 'Phone', 'assessment' => 'Assessment / test'];

    public const STATUSES = ['scheduled' => 'Scheduled', 'done' => 'Done', 'cancelled' => 'Cancelled', 'no_show' => 'Did not attend'];

    public const COLORS = ['scheduled' => 'warning', 'done' => 'success', 'cancelled' => 'gray', 'no_show' => 'danger'];

    public const RECOMMENDATIONS = ['hire' => 'Hire', 'maybe' => 'Maybe', 'no' => 'Do not hire'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'score' => 'integer', 'duration_min' => 'integer'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'application_id');
    }

    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interviewer_id');
    }
}
