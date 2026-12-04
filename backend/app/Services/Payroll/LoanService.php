<?php

namespace App\Services\Payroll;

use App\Models\Accounting\Account;
use App\Models\Accounting\Employee;
use App\Models\Hr\Loan;
use App\Models\User;
use App\Services\Accounting\Ledger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Staff loans and salary advances: paid out from the bank (Dr Staff loans / Cr bank) and recovered through payroll. */
class LoanService
{
    public function __construct(private Ledger $ledger) {}

    public function issue(Employee $e, array $d, ?User $by): Loan
    {
        $principal = round((float) $d['principal'], 2);
        $instalment = round((float) $d['instalment'], 2);
        if ($principal <= 0 || $instalment <= 0) {
            throw ValidationException::withMessages(['principal' => 'Enter the amount and the instalment.']);
        }
        if ($instalment > $principal) {
            $instalment = $principal;
        }

        return DB::transaction(function () use ($e, $d, $principal, $instalment, $by) {
            $loan = Loan::query()->create([
                'employee_id' => $e->id, 'kind' => $d['kind'] ?? 'loan', 'description' => $d['description'] ?? null, 'issued_on' => $d['issued_on'],
                'principal' => $principal, 'instalment' => $instalment, 'interest_rate' => (float) ($d['interest_rate'] ?? 0),
                'first_deduction_on' => $d['first_deduction_on'] ?? null, 'created_by' => $by?->id,
            ]);
            if (! empty($d['bank_account_id'])) {
                $entry = $this->ledger->post(['date' => $d['issued_on'], 'reference' => ($loan->kind === 'advance' ? 'Salary advance ' : 'Staff loan ').$e->name,
                    'memo' => $loan->description, 'source_event' => 'issue'], [
                    ['account_id' => Account::system('staff_loans')->id, 'debit' => $principal, 'description' => 'Staff loan to '.$e->name],
                    ['account_id' => (int) $d['bank_account_id'], 'credit' => $principal, 'description' => 'Staff loan to '.$e->name],
                ], $loan, $by);
                $loan->update(['journal_entry_id' => $entry->id]);
            }

            return $loan;
        });
    }

    /** Write off what is still owed (Dr Bad debts / Cr Staff loans). Debt forgiven is taxable — add it as a fringe benefit if it applies. */
    public function writeOff(Loan $loan, string $date, ?User $by): Loan
    {
        if ($loan->status !== 'active') {
            throw ValidationException::withMessages(['status' => 'Only an active loan can be written off.']);
        }
        $balance = $loan->balance();

        return DB::transaction(function () use ($loan, $balance, $date, $by) {
            if ($balance > 0 && $loan->journal_entry_id) {
                $this->ledger->post(['date' => $date, 'reference' => 'Loan write-off '.$loan->employee?->name, 'source_event' => 'write-off'], [
                    ['account_id' => Account::system('bad_debts')->id, 'debit' => $balance, 'description' => 'Staff loan written off'],
                    ['account_id' => Account::system('staff_loans')->id, 'credit' => $balance, 'description' => 'Staff loan written off'],
                ], $loan, $by);
            }
            $loan->update(['status' => 'written_off']);

            return $loan;
        });
    }

    /** @return array<int, array{date:string, description:string, amount:float, balance:float}> */
    public function statement(Loan $loan): array
    {
        $rows = [['date' => $loan->issued_on->toDateString(), 'description' => \App\Models\Hr\Loan::KINDS[$loan->kind] ?? 'Loan', 'amount' => $loan->principal, 'balance' => $loan->principal]];
        $bal = $loan->principal;
        foreach ($loan->recoveries()->with('payslip.run')->get()->filter(fn ($l) => $l->payslip?->run?->status === 'finalised')
            ->sortBy(fn ($l) => $l->payslip->run->pay_date) as $l) {
            $bal = round($bal - $l->amount, 2);
            $rows[] = ['date' => $l->payslip->run->pay_date->toDateString(), 'description' => 'Payroll '.$l->payslip->run->label(), 'amount' => -$l->amount, 'balance' => $bal];
        }

        return $rows;
    }
}
