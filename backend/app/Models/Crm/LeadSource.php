<?php

namespace App\Models\Crm;

use Illuminate\Database\Eloquent\Model;

class LeadSource extends Model
{
    protected $table = 'crm_lead_sources';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function options(): array
    {
        return static::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function idFor(string $name): int
    {
        return (int) static::query()->firstOrCreate(['name' => $name])->id;
    }
}
