<?php

namespace App\Models\Marketing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A saved audience: which lists (leads, customer contacts, newsletter) and which filters. See SegmentService. */
class Segment extends Model
{
    protected $table = 'mkt_segments';

    protected $guarded = ['id'];

    public const AUDIENCES = ['leads' => 'Leads (who agreed to be contacted)', 'customers' => 'Customer contacts', 'newsletter' => 'Newsletter subscribers'];

    protected function casts(): array
    {
        return ['rules' => 'array'];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public static function options(): array
    {
        return static::query()->orderBy('name')->pluck('name', 'id')->all();
    }
}
