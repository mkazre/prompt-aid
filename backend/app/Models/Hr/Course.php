<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A training course / certification. Mandatory courses (for everyone or one department) feed the compliance matrix; certificates can expire. */
class Course extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_courses';

    protected $guarded = ['id'];

    public const CATEGORIES = ['compliance' => 'Compliance (POPIA, policies)', 'clinical' => 'Clinical / professional', 'safety' => 'Health & safety / first aid',
        'induction' => 'Induction', 'technical' => 'Technical / systems', 'soft_skills' => 'Soft skills & customer care', 'leadership' => 'Leadership & management'];

    public const DELIVERY = ['in_person' => 'In person', 'online' => 'Online', 'on_the_job' => 'On the job', 'blended' => 'Blended'];

    protected function casts(): array
    {
        return ['duration_hours' => 'float', 'cost_per_person' => 'float', 'validity_months' => 'integer', 'is_mandatory' => 'boolean', 'is_active' => 'boolean', 'nqf_level' => 'integer'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(TrainingRecord::class, 'course_id');
    }

    public static function options(): array
    {
        return self::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }
}
