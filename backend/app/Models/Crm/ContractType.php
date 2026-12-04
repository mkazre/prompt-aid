<?php

namespace App\Models\Crm;

use Illuminate\Database\Eloquent\Model;

/** Practice listing agreement, POPIA operator agreement, corporate wellness… with a starting text. */
class ContractType extends Model
{
    protected $table = 'crm_contract_types';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'default_months' => 'integer'];
    }

    public static function options(): array
    {
        return static::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }
}
