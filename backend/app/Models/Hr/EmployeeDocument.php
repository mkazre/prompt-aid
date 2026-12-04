<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Files in the employee's HR vault (stored on the private "local" disk; downloaded through an access-checked route). */
class EmployeeDocument extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_documents';

    protected $guarded = ['id'];

    public const CATEGORIES = [
        'contract' => 'Employment contract', 'id' => 'ID / passport', 'qualification' => 'Qualification', 'permit' => 'Work permit / visa',
        'registration' => 'Professional registration', 'tax' => 'Tax / bank confirmation', 'warning' => 'Disciplinary', 'medical' => 'Medical certificate',
        'policy' => 'Signed policy', 'other' => 'Other',
    ];

    protected function casts(): array
    {
        return ['expires_on' => \App\Casts\DateOnly::class];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
