<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChecklistTemplateItem extends Model
{
    protected $table = 'hr_checklist_template_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['requires_upload' => 'boolean', 'due_days' => 'integer', 'sort' => 'integer'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ChecklistTemplate::class, 'template_id');
    }
}
