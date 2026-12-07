<?php

namespace App\Models\Marketing;

use App\Models\Accounting\Bill;
use App\Models\Crm\Lead;
use App\Models\Sales\Opportunity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Campaign extends Model
{
    protected $table = 'mkt_campaigns';

    protected $guarded = ['id'];

    public const KINDS = ['email' => 'Email', 'event' => 'Event / expo', 'ads' => 'Online ads', 'print' => 'Print / radio', 'other' => 'Other'];

    public const STATUSES = ['draft' => 'Draft', 'scheduled' => 'Scheduled', 'sending' => 'Sending', 'sent' => 'Sent', 'cancelled' => 'Cancelled'];

    public const STATUS_COLORS = ['draft' => 'gray', 'scheduled' => 'info', 'sending' => 'warning', 'sent' => 'success', 'cancelled' => 'danger'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'started_at' => 'datetime', 'sent_at' => 'datetime', 'cost' => 'float'];
    }

    protected static function booted(): void
    {
        static::creating(function (Campaign $c) {
            if (! $c->code) {
                do {
                    $code = Str::lower(Str::random(8));
                } while (static::query()->where('code', $code)->exists());
                $c->code = $code;
            }
        });
    }

    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class);
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    public function isEmail(): bool
    {
        return $this->kind === 'email';
    }

    public function editable(): bool
    {
        return in_array($this->status, ['draft', 'scheduled'], true);
    }

    public static function options(): array
    {
        return static::query()->where('status', '!=', 'cancelled')->orderByDesc('id')->limit(200)->pluck('name', 'id')->all();
    }
}
