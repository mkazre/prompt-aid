<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A complaint an employee lodges with HR (from My workspace or captured by HR). Confidential. */
class Grievance extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_grievances';

    protected $guarded = ['id'];

    public const CATEGORIES = ['working_conditions' => 'Working conditions', 'treatment' => 'Treatment by a manager or colleague', 'harassment' => 'Harassment / bullying',
        'discrimination' => 'Unfair discrimination', 'pay' => 'Pay or benefits', 'health_safety' => 'Health & safety', 'other' => 'Other'];

    public const STATUSES = ['lodged' => 'Lodged', 'investigating' => 'Being looked into', 'resolved' => 'Resolved', 'escalated' => 'Escalated (formal / CCMA)', 'withdrawn' => 'Withdrawn'];

    public const COLORS = ['lodged' => 'warning', 'investigating' => 'info', 'resolved' => 'success', 'escalated' => 'danger', 'withdrawn' => 'gray'];

    protected static function booted(): void
    {
        static::creating(function (self $g) {
            if (! $g->reference) {
                $n = (int) self::query()->max('id') + 1;
                do {
                    $ref = 'GR-'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT);
                } while (self::query()->where('reference', $ref)->exists());
                $g->reference = $ref;
            }
        });
    }

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function against(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'against_employee_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
