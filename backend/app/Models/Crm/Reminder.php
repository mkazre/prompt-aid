<?php

namespace App\Models\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Call Dr Naidoo back on Tuesday" — notified in the admin panel when due. */
class Reminder extends Model
{
    protected $table = 'crm_reminders';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['remind_at' => 'datetime', 'notified_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): ?Model
    {
        return match ($this->subject_type) {
            'lead' => Lead::query()->find($this->subject_id),
            'customer' => \App\Models\Accounting\Contact::query()->find($this->subject_id),
            'opportunity' => \App\Models\Sales\Opportunity::query()->find($this->subject_id),
            default => null,
        };
    }

    public function subjectLabel(): string
    {
        $s = $this->subject();

        return $s instanceof Lead || $s instanceof \App\Models\Sales\Opportunity ? $s->label() : ($s?->name ?? '—');
    }
}
