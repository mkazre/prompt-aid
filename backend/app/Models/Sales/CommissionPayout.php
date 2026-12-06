<?php

namespace App\Models\Sales;

use App\Models\Accounting\Bill;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A month's commission paid to one rep (through payroll) or one agent (a supplier bill). */
class CommissionPayout extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'sales_commission_payouts';

    protected $guarded = ['id'];

    public const METHODS = ['payroll' => 'With salary (payroll)', 'bill' => 'Supplier bill'];

    protected function casts(): array
    {
        return ['period' => \App\Casts\DateOnly::class, 'amount' => 'float', 'cancelled_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::created(function (self $p) {
            if (! $p->number) {
                $p->forceFill(['number' => 'COM-'.str_pad((string) $p->id, 5, '0', STR_PAD_LEFT)])->saveQuietly();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class, 'payout_id');
    }

    public function payeeLabel(): string
    {
        return $this->agent ? $this->agent->label() : ($this->user?->name ?? '—');
    }

    /** Where the money is: queued in payroll / bill to pay / bill paid. */
    public function stateLabel(): string
    {
        if ($this->status === 'cancelled') {
            return 'Cancelled';
        }
        if ($this->method === 'bill') {
            return match ($this->bill?->status) {
                'paid' => 'Paid',
                'partial' => 'Part paid',
                'void' => 'Bill voided',
                default => 'Bill to pay',
            };
        }
        $run = $this->payroll_input_id ? \App\Models\Accounting\PayrollInput::query()->with('run')->find($this->payroll_input_id)?->run : null;

        return $run?->status === 'finalised' ? 'Paid with salary' : ($run ? 'In payroll (draft)' : 'Waiting for next payroll');
    }
}
