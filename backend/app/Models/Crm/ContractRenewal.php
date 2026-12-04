<?php

namespace App\Models\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractRenewal extends Model
{
    protected $table = 'crm_contract_renewals';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['old_end_date' => \App\Casts\DateOnly::class, 'new_end_date' => \App\Casts\DateOnly::class, 'old_value' => 'float', 'new_value' => 'float'];
    }

    public function renewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'renewed_by');
    }
}
