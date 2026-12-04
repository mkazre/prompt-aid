<?php

namespace App\Services\Payroll;

use App\Models\Accounting\Employee;
use App\Models\Accounting\PayItem;
use App\Models\Accounting\PayrollInput;
use App\Models\Accounting\PayrollRun;
use App\Services\Accounting\PayrollService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Payroll inputs created by HR workflows (approved timesheets, expense claims, late unpaid leave). An input joins the first
 * draft run for the employee's pay frequency that ends on/after its date (and that run is recalculated); otherwise it waits
 * for the next run. Each input remembers its source so it can be withdrawn again while it is not yet finalised.
 */
class InputQueue
{
    public function __construct(private PayrollService $payroll) {}

    /** @param  array<string, mixed>  $attrs  kind, pay_item_id|code, quantity, amount, effective_date, notes, created_by */
    public function add(Employee $e, string $sourceType, int $sourceId, array $attrs): PayrollInput
    {
        if (isset($attrs['code'])) {
            $item = PayItem::byCode($attrs['code']);
            if (! $item) {
                throw ValidationException::withMessages(['payroll' => 'Pay item '.$attrs['code'].' is missing — open Payroll setup → Pay items once to restore the standard items.']);
            }
            $attrs['pay_item_id'] = $item->id;
            unset($attrs['code']);
        }
        $input = PayrollInput::query()->create($attrs + ['kind' => 'item', 'employee_id' => $e->id, 'source_type' => $sourceType, 'source_id' => $sourceId]);
        $run = PayrollRun::query()->where('frequency', $e->pay_frequency ?? 'monthly')->where('status', 'draft')
            ->whereDate('period_end', '>=', $input->effective_date->toDateString())->orderBy('period_start')->first();
        if ($run && $input->effective_date->lte($run->period_end)) {
            $input->update(['payroll_run_id' => $run->id]);
            $this->payroll->recalculateEmployee($run, $e->fresh());
        }

        return $input;
    }

    /** Inputs from this source that are already in a finalised payroll (can't be withdrawn). */
    public function locked(string $sourceType, int $sourceId): Collection
    {
        return PayrollInput::query()->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->whereHas('run', fn ($query) => $query->where('status', 'finalised'))->get();
    }

    /** Withdraw this source's inputs (refused if any is in a finalised payroll); draft runs they were in are recalculated. */
    public function remove(string $sourceType, int $sourceId): void
    {
        if ($this->locked($sourceType, $sourceId)->isNotEmpty()) {
            throw ValidationException::withMessages(['payroll' => 'This is already in a finalised payroll. Reopen that payroll run first, or correct it in the next run.']);
        }
        $inputs = PayrollInput::query()->with(['run', 'employee'])->where('source_type', $sourceType)->where('source_id', $sourceId)->get();
        $recalc = [];
        foreach ($inputs as $in) {
            if ($in->run && $in->run->status === 'draft' && $in->employee) {
                $recalc[$in->run->id.'-'.$in->employee_id] = [$in->run, $in->employee];
            }
            $in->delete();
        }
        foreach ($recalc as [$run, $employee]) {
            $this->payroll->recalculateEmployee($run, $employee->fresh());
        }
    }
}
