<?php

namespace App\Models\Crm;

use App\Models\Accounting\Invoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A stage of a project; on fixed-price projects it carries the amount billed when it is reached. */
class Milestone extends Model
{
    protected $table = 'crm_milestones';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_date' => \App\Casts\DateOnly::class, 'amount' => 'float', 'completed_at' => 'datetime', 'sort' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
