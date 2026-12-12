<?php

namespace App\Models\Team;

use Illuminate\Database\Eloquent\Model;

/** Monthly KPI target: user_id null = the team default, otherwise one officer's own target. */
class KpiTarget extends Model
{
    protected $table = 'officer_kpi_targets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['target' => 'float'];
    }
}
