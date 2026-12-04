<?php

namespace App\Models\Crm;

use App\Models\Accounting\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Time spent on a project (or one of its tasks). A running timer has started_at set and is not counted until stopped. */
class TimeEntry extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'crm_time_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'minutes' => 'integer', 'is_billable' => 'boolean', 'hourly_rate' => 'float', 'started_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function isRunning(): bool
    {
        return $this->started_at !== null;
    }

    public function hours(): float
    {
        return round($this->minutes / 60, 2);
    }

    public function amount(): float
    {
        return $this->is_billable ? round($this->minutes / 60 * (float) $this->hourly_rate, 2) : 0.0;
    }

    public static function format(int $minutes): string
    {
        return intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
