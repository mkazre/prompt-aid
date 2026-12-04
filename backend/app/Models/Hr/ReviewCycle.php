<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A performance review round (annual, mid-year, probation…): goals are scored by the employee and their manager, then HR calibrates. */
class ReviewCycle extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_review_cycles';

    protected $guarded = ['id'];

    public const KINDS = ['annual' => 'Annual review', 'mid_year' => 'Mid-year review', 'quarterly' => 'Quarterly check-in', 'probation' => 'Probation review', 'project' => 'Project review'];

    public const STATUSES = ['draft' => 'Draft', 'open' => 'Open', 'calibration' => 'Calibration', 'closed' => 'Closed'];

    public const COLORS = ['draft' => 'gray', 'open' => 'warning', 'calibration' => 'info', 'closed' => 'success'];

    /** The 5-point rating scale used everywhere. */
    public const SCALE = [1 => 'Unacceptable', 2 => 'Needs improvement', 3 => 'Meets expectations', 4 => 'Exceeds expectations', 5 => 'Outstanding'];

    protected function casts(): array
    {
        return ['period_start' => \App\Casts\DateOnly::class, 'period_end' => \App\Casts\DateOnly::class, 'self_due' => \App\Casts\DateOnly::class,
            'manager_due' => \App\Casts\DateOnly::class, 'self_review' => 'boolean'];
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'cycle_id');
    }

    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class, 'cycle_id');
    }

    /** @return array<int,string> 1 => "1 · Unacceptable" … */
    public static function scaleOptions(): array
    {
        return collect(self::SCALE)->map(fn ($l, $k) => $k.' · '.$l)->all();
    }

    public static function ratingLabel(?float $r): string
    {
        if ($r === null) {
            return '—';
        }

        return rtrim(rtrim(number_format($r, 2), '0'), '.').' · '.self::SCALE[(int) max(1, min(5, round($r)))];
    }
}
