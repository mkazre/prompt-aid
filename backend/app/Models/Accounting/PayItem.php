<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A line that can appear on a payslip: an earning, allowance, fringe benefit, deduction or company contribution. */
class PayItem extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'acc_pay_items';

    protected $guarded = ['id'];

    public const CATEGORIES = [
        'earning' => 'Earning', 'allowance' => 'Allowance', 'fringe_benefit' => 'Fringe benefit (non-cash, taxable)',
        'deduction' => 'Deduction', 'company_contribution' => 'Company contribution',
    ];

    public const CALC_TYPES = [
        'fixed' => 'Fixed amount', 'hours_x_rate' => 'Hours Ã— hourly rate Ã— multiplier', 'days_x_rate' => 'Days Ã— daily rate Ã— multiplier',
        'percent_of_basic' => '% of basic pay', 'percent_of_value' => '% of a value (e.g. company car)',
    ];

    public const DEDUCTION_TYPES = [
        'pension' => 'Pension fund', 'provident' => 'Provident fund', 'retirement_annuity' => 'Retirement annuity', 'medical' => 'Medical aid',
        'union' => 'Union fees', 'garnishee' => 'Garnishee / court order', 'loan' => 'Staff loan', 'advance' => 'Salary advance',
        'income_protection' => 'Income protection / insurance', 'other' => 'Other',
    ];

    /** Retirement-fund types: deductible for PAYE within the 27.5% / annual cap. */
    public const RETIREMENT = ['pension', 'provident', 'retirement_annuity'];

    protected function casts(): array
    {
        return ['multiplier' => 'float', 'default_percent' => 'float', 'taxable_percent' => 'float', 'is_irregular' => 'boolean',
            'uif_applies' => 'boolean', 'sdl_applies' => 'boolean', 'coida_applies' => 'boolean', 'is_system' => 'boolean', 'is_active' => 'boolean'];
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }

    public function liabilityAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'liability_account_id');
    }

    public function isCash(): bool
    {
        return in_array($this->category, ['earning', 'allowance'], true);
    }

    public static function byCode(string $code): ?self
    {
        return static::query()->where('code', $code)->first();
    }

    /** @param  array<int,string>|null  $categories */
    public static function options(?array $categories = null, bool $includeSystemOnly = false): array
    {
        return static::query()->where('is_active', true)
            ->when($categories, fn ($query) => $query->whereIn('category', $categories))
            ->unless($includeSystemOnly, fn ($query) => $query->whereNotIn('code', ['BASIC', 'LOAN', 'ADVANCE', 'LOANFB', 'EXPCLAIM']))
            ->orderBy('category')->orderBy('sort')->orderBy('name')->get()
            ->mapWithKeys(fn (self $i) => [$i->id => $i->name.' ('.(self::CATEGORIES[$i->category] ?? $i->category).')'])->all();
    }
}
