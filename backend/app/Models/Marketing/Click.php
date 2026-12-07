<?php

namespace App\Models\Marketing;

use Illuminate\Database\Eloquent\Model;

class Click extends Model
{
    protected $table = 'mkt_clicks';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['clicked_at' => 'datetime'];
    }
}
