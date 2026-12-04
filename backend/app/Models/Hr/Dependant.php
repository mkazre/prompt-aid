<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Dependant extends Model
{
    protected $table = 'hr_dependants';

    protected $guarded = ['id'];

    public const RELATIONSHIPS = ['spouse' => 'Spouse / partner', 'child' => 'Child', 'parent' => 'Parent', 'other' => 'Other'];

    protected function casts(): array
    {
        return ['date_of_birth' => \App\Casts\DateOnly::class, 'id_number' => 'encrypted', 'on_medical_aid' => 'boolean'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
