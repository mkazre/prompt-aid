<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A reusable onboarding or offboarding checklist (tasks for HR, IT, the manager and the employee). */
class ChecklistTemplate extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_checklist_templates';

    protected $guarded = ['id'];

    public const KINDS = ['onboarding' => 'Onboarding (new starter)', 'offboarding' => 'Offboarding (leaver)'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ChecklistTemplateItem::class, 'template_id')->orderBy('sort')->orderBy('id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** The template to use for an employee: their department's own, else the general default. */
    public static function defaultFor(string $kind, ?int $departmentId = null): ?self
    {
        $q = fn () => self::query()->where('kind', $kind)->where('is_active', true);

        return ($departmentId ? $q()->where('department_id', $departmentId)->orderByDesc('is_default')->first() : null)
            ?? $q()->whereNull('department_id')->where('is_default', true)->first()
            ?? $q()->whereNull('department_id')->orderBy('id')->first();
    }

    public static function options(string $kind): array
    {
        return self::query()->where('kind', $kind)->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all();
    }
}
