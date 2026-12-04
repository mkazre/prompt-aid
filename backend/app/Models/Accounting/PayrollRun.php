<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_payroll_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'pay_date' => \App\Casts\DateOnly::class, 'total_gross' => 'float', 'total_paye' => 'float', 'total_uif' => 'float',
            'total_sdl' => 'float', 'total_net' => 'float',
        ];
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function taxTable(): BelongsTo
    {
        return $this->belongsTo(PayrollTaxTable::class, 'tax_table_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
