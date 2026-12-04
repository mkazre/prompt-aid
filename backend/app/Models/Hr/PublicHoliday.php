<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

/** An extra public holiday declared for one year (e.g. an election day). The statutory ones are calculated. */
class PublicHoliday extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_public_holidays';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class];
    }
}
