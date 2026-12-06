<?php

namespace App\Models\Sales;

use App\Models\Accounting\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One commission earning (or reversal) for a rep or an agent, from a payment on a deal's invoice. */
class Commission extends Model
{
    protected $table = 'sales_commissions';

    protected $guarded = ['id'];

    public const STATUSES = ['pending' => 'Not paid out yet', 'paid' => 'Paid out', 'void' => 'Void'];

    public const STATUS_COLORS = ['pending' => 'warning', 'paid' => 'success', 'void' => 'gray'];

    protected function casts(): array
    {
        return ['base' => 'float', 'rate' => 'float', 'amount' => 'float', 'earned_on' => \App\Casts\DateOnly::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CommissionPlan::class, 'plan_id');
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(CommissionPayout::class, 'payout_id');
    }

    public function payeeLabel(): string
    {
        return $this->agent ? $this->agent->label().' · agent' : ($this->user?->name ?? '—');
    }

    public function scopePayee(Builder $query, ?int $userId, ?int $agentId): Builder
    {
        return $agentId ? $query->where('agent_id', $agentId) : $query->where('user_id', $userId)->whereNull('agent_id');
    }
}
