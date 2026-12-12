<?php

namespace App\Models\Field;

use App\Models\Sales\Visit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An officer's working day: GPS-verified start and end (POPIA: read only when the officer taps). */
class Shift extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'field_shifts';

    protected $guarded = ['id'];

    public const STATUSES = ['on_duty' => 'On duty', 'ended' => 'Ended', 'not_closed' => 'Not checked out'];

    public const COLORS = ['on_duty' => 'info', 'ended' => 'success', 'not_closed' => 'danger'];

    protected function casts(): array
    {
        return ['work_date' => \App\Casts\DateOnly::class, 'started_at' => 'datetime', 'ended_at' => 'datetime', 'location_purged_at' => 'datetime',
            'start_lat' => 'float', 'start_lng' => 'float', 'end_lat' => 'float', 'end_lng' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class, 'shift_id');
    }

    /** Minutes worked (to now while on duty). */
    public function minutes(): ?int
    {
        $end = $this->ended_at ?? ($this->status === 'on_duty' ? now() : null);

        return $end ? max(0, (int) $this->started_at->diffInMinutes($end)) : null;
    }

    public static function hours(?int $minutes): string
    {
        return $minutes === null ? '—' : intdiv($minutes, 60).'h'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
