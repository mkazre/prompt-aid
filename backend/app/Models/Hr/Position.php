<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Position extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_positions';

    protected $guarded = ['id'];

    /** Employment Equity Act occupational levels (EEA2 / EEA4 / WSP). */
    public const LEVELS = [
        'top_management' => 'Top management',
        'senior_management' => 'Senior management',
        'professional' => 'Professionally qualified & experienced specialists / mid-management',
        'skilled' => 'Skilled technical & academically qualified / junior management / supervisors',
        'semi_skilled' => 'Semi-skilled & discretionary decision making',
        'unskilled' => 'Unskilled & defined decision making',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'salary_min' => 'float', 'salary_max' => 'float', 'headcount' => 'integer'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function reportsTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reports_to_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public static function options(): array
    {
        return static::query()->where('is_active', true)->orderBy('title')->pluck('title', 'id')->all();
    }
}
