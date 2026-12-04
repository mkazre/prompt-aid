<?php

namespace App\Models\Crm;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A column on the lead board (New, Contacted, Qualified…). */
class LeadStatus extends Model
{
    protected $table = 'crm_lead_statuses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort' => 'integer'];
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'status_id');
    }

    public static function options(): array
    {
        return static::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->pluck('name', 'id')->all();
    }

    public static function firstId(): ?int
    {
        $id = static::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->value('id');

        return $id ? (int) $id : null;
    }
}
