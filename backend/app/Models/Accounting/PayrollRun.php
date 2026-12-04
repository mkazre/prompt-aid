<?php

namespace App\Models\Accounting;

use Carbon\Carbon;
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
            'pay_date' => \App\Casts\DateOnly::class, 'period_start' => \App\Casts\DateOnly::class, 'period_end' => \App\Casts\DateOnly::class,
            'total_gross' => 'float', 'total_paye' => 'float', 'total_uif' => 'float', 'total_sdl' => 'float', 'total_net' => 'float',
            'total_employer' => 'float', 'total_eti' => 'float', 'total_deductions' => 'float', 'salaries_paid_at' => 'datetime',
        ];
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function inputs(): HasMany
    {
        return $this->hasMany(PayrollInput::class);
    }

    public function taxTable(): BelongsTo
    {
        return $this->belongsTo(PayrollTaxTable::class, 'tax_table_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function paymentEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'payment_entry_id');
    }

    public function label(): string
    {
        $f = $this->frequency ?? 'monthly';
        if ($f === 'monthly' && preg_match('/^\d{4}-\d{2}$/', (string) $this->period)) {
            return Carbon::parse($this->period.'-01')->format('F Y');
        }

        return ($f === 'weekly' ? 'Week ' : 'Fortnight ').($this->period_start?->format('j M') ?? '').' – '.($this->period_end?->format('j M Y') ?? '');
    }
}
