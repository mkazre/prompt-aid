<?php

namespace App\Models\Team;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An officer's end-of-day activity report: what they wrote, plus a snapshot of the day's system activity. */
class DailyReport extends Model
{
    protected $table = 'officer_daily_reports';

    protected $guarded = ['id'];

    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Submitted', 'returned' => 'Returned for more detail', 'reviewed' => 'Reviewed'];

    public const COLORS = ['draft' => 'gray', 'submitted' => 'info', 'returned' => 'warning', 'reviewed' => 'success'];

    protected function casts(): array
    {
        return ['report_date' => \App\Casts\DateOnly::class, 'metrics' => 'array', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'is_late' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
