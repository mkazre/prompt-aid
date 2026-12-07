<?php

namespace App\Models\Marketing;

use App\Models\Crm\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Enrollment extends Model
{
    protected $table = 'mkt_enrollments';

    protected $guarded = ['id'];

    public const STATUSES = ['active' => 'Running', 'completed' => 'Finished', 'stopped' => 'Stopped'];

    public const STATUS_COLORS = ['active' => 'info', 'completed' => 'success', 'stopped' => 'gray'];

    protected function casts(): array
    {
        return ['next_at' => 'datetime'];
    }

    public function sequence(): BelongsTo
    {
        return $this->belongsTo(Sequence::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function enrolledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enrolled_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
