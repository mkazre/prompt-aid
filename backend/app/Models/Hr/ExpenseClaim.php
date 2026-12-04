<?php

namespace App\Models\Hr;

use App\Models\Accounting\Employee;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\PayrollInput;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Out-of-pocket business expenses an employee claims back, paid with the payroll or straight from the bank. */
class ExpenseClaim extends Model
{
    use \App\Concerns\Auditable;

    protected $table = 'hr_expense_claims';

    protected $guarded = ['id'];

    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Awaiting approval', 'approved' => 'Approved — to be paid', 'declined' => 'Declined', 'paid' => 'Paid'];

    public const COLORS = ['draft' => 'gray', 'submitted' => 'warning', 'approved' => 'info', 'declined' => 'danger', 'paid' => 'success'];

    public const PAYOUTS = ['payroll' => 'With the next payroll', 'bank' => 'Separate bank payment'];

    /** category => [label, default expense account code] */
    public const CATEGORIES = [
        'mileage' => ['Business travel — own car (per km)', '6060'],
        'fuel' => ['Fuel / tolls / parking', '6060'],
        'travel' => ['Flights, trains, taxis & car hire', '6060'],
        'accommodation' => ['Accommodation', '6065'],
        'meals' => ['Meals while travelling', '6065'],
        'entertainment' => ['Client entertainment', '6150'],
        'phone' => ['Phone & data', '6040'],
        'stationery' => ['Stationery & office supplies', '6100'],
        'software' => ['Software & subscriptions', '6110'],
        'training' => ['Training & courses', '6130'],
        'medical_supplies' => ['Medical supplies & PPE', '6170'],
        'other' => ['Other', '6900'],
    ];

    protected function casts(): array
    {
        return ['total' => 'float', 'vat_total' => 'float', 'submitted_at' => 'datetime', 'decided_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public static function categoryOptions(): array
    {
        return collect(self::CATEGORIES)->map(fn ($c) => $c[0])->all();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ExpenseClaimLine::class, 'claim_id')->orderBy('date')->orderBy('id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function paymentEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'payment_entry_id');
    }

    public function payrollInput(): BelongsTo
    {
        return $this->belongsTo(PayrollInput::class, 'payroll_input_id');
    }
}
