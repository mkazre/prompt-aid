<?php

namespace App\Services\Hr;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Employee;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\TaxRate;
use App\Models\Hr\ExpenseClaim;
use App\Models\User;
use App\Services\Accounting\Ledger;
use App\Services\Payroll\InputQueue;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Expense claims: the employee captures lines with slips → submits → manager / HR approves → paid with the next payroll
 * (a non-taxable reimbursement, not on the IRP5) or by a separate bank payment.
 *  Approval posts:  Dr expense accounts (excl. VAT) + Dr VAT input  /  Cr 2370 Employee expense claims payable.
 *  Bank payment:    Dr 2370 / Cr bank.   Payroll: the "Expense claim reimbursement" line debits 2370 when the run is finalised.
 * Business travel in a private car is claimed per km at the rate in Payroll settings (SARS simplified rate by default).
 */
class ExpenseClaimService
{
    public const SOURCE = 'expense_claim';

    public function __construct(private Ledger $ledger) {}

    /** Create or update a draft claim. $lines: date, category, description, amount, vat_amount, distance_km, receipt_path, receipt_name, account_id, visit_id */
    public function save(Employee $e, array $d, ?ExpenseClaim $claim = null): ExpenseClaim
    {
        if ($claim && ! in_array($claim->status, ['draft', 'declined'], true)) {
            throw ValidationException::withMessages(['status' => 'A claim that has been submitted can\'t be changed.']);
        }
        $title = trim((string) ($d['title'] ?? ''));
        if ($title === '') {
            throw ValidationException::withMessages(['title' => 'Give the claim a short title (e.g. "Client visit, Durban").']);
        }
        $s = AccountingSetting::current();
        $rows = [];
        foreach (array_values($d['lines'] ?? []) as $i => $l) {
            $cat = $l['category'] ?? 'other';
            if (! isset(ExpenseClaim::CATEGORIES[$cat])) {
                throw ValidationException::withMessages(["lines.$i.category" => 'Choose a category.']);
            }
            $date = Carbon::parse($l['date'] ?? now())->startOfDay();
            if ($date->gt(now()->endOfDay())) {
                throw ValidationException::withMessages(["lines.$i.date" => 'An expense can\'t be in the future.']);
            }
            $km = null;
            if ($cat === 'mileage') {
                $km = round((float) ($l['distance_km'] ?? 0), 1);
                if ($km <= 0) {
                    throw ValidationException::withMessages(["lines.$i.distance_km" => 'Enter the business kilometres travelled.']);
                }
                $amount = round($km * (float) ($s->mileage_rate ?: 4.84), 2);
                $vat = 0.0;
            } else {
                $amount = round((float) ($l['amount'] ?? 0), 2);
                $vat = round((float) ($l['vat_amount'] ?? 0), 2);
            }
            if ($amount <= 0) {
                throw ValidationException::withMessages(["lines.$i.amount" => 'Enter the amount paid.']);
            }
            if ($vat < 0 || $vat > round($amount * 15 / 115, 2) + 0.01) {
                throw ValidationException::withMessages(["lines.$i.vat_amount" => 'VAT can be at most 15/115 of the amount (R'.number_format($amount * 15 / 115, 2).').']);
            }
            $receipt = $l['receipt_path'] ?? null;
            if ($cat !== 'mileage' && ! $receipt && $amount > (float) ($s->receipt_required_over ?? 0)) {
                throw ValidationException::withMessages(["lines.$i.receipt_path" => 'Attach the slip / invoice for "'.($l['description'] ?? ExpenseClaim::CATEGORIES[$cat][0]).'".']);
            }
            $visitId = null;
            if (! empty($l['visit_id']) && \App\Services\Field\TransportService::ready()) {
                $visitId = \App\Services\Field\TransportService::checkLink((int) $l['visit_id'], $cat, $date->toDateString(), $e, $claim?->id, $i)->id;
                if (in_array($visitId, array_column(array_filter($rows, fn ($r) => $r['category'] === $cat), 'visit_id'), true)) {
                    throw ValidationException::withMessages(["lines.$i.visit_id" => 'That visit is already on this claim for the same kind of transport.']);
                }
            }
            $desc = trim((string) ($l['description'] ?? '')) ?: ExpenseClaim::CATEGORIES[$cat][0];
            $rows[] = ['date' => $date->toDateString(), 'category' => $cat, 'description' => mb_substr($desc, 0, 255), 'amount' => $amount, 'vat_amount' => $vat,
                'distance_km' => $km, 'receipt_path' => $receipt, 'receipt_name' => $l['receipt_name'] ?? ($receipt ? basename($receipt) : null),
                'account_id' => $l['account_id'] ?? null] + (\App\Services\Field\TransportService::ready() ? ['visit_id' => $visitId] : []);
        }
        if (! $rows) {
            throw ValidationException::withMessages(['lines' => 'Add at least one expense.']);
        }

        return DB::transaction(function () use ($e, $d, $claim, $title, $rows) {
            $old = $claim ? $claim->lines()->pluck('receipt_path')->filter()->all() : [];
            $claim ??= new ExpenseClaim(['employee_id' => $e->id, 'reference' => 'TMP-'.uniqid(), 'status' => 'draft']);
            $claim->fill(['title' => mb_substr($title, 0, 255), 'payout' => in_array($d['payout'] ?? null, array_keys(ExpenseClaim::PAYOUTS), true) ? $d['payout'] : 'payroll',
                'status' => 'draft', 'decision_note' => $claim->status === 'declined' ? $claim->decision_note : null])->save();
            if (str_starts_with($claim->reference, 'TMP-')) {
                $claim->update(['reference' => 'EC-'.str_pad((string) $claim->id, 5, '0', STR_PAD_LEFT)]);
            }
            $claim->lines()->delete();
            $claim->lines()->createMany($rows);
            // Slips removed from the claim are deleted from storage.
            foreach (array_diff($old, array_column($rows, 'receipt_path')) as $gone) {
                Storage::disk('local')->delete($gone);
            }
            $this->totals($claim);

            return $claim->fresh('lines');
        });
    }

    private function totals(ExpenseClaim $c): void
    {
        $c->update(['total' => round($c->lines()->sum('amount'), 2), 'vat_total' => round($c->lines()->sum('vat_amount'), 2)]);
    }

    public function submit(ExpenseClaim $c): ExpenseClaim
    {
        if (! in_array($c->status, ['draft', 'declined'], true)) {
            throw ValidationException::withMessages(['status' => 'Already submitted.']);
        }
        if ($c->lines()->count() === 0) {
            throw ValidationException::withMessages(['lines' => 'Add at least one expense.']);
        }
        $c->update(['status' => 'submitted', 'submitted_at' => now(), 'decided_by' => null, 'decided_at' => null, 'decision_note' => null]);
        EssAccess::notifyApprovers($c->employee, 'Expense claim: '.$c->employee->name, $c->reference.' · '.$c->title.' · R'.number_format($c->total, 2), 'claims');

        return $c->fresh();
    }

    public function delete(ExpenseClaim $c): void
    {
        if (! in_array($c->status, ['draft', 'declined'], true)) {
            throw ValidationException::withMessages(['status' => 'Only a draft claim can be deleted.']);
        }
        DB::transaction(function () use ($c) {
            $paths = $c->lines()->pluck('receipt_path')->filter()->all();
            $c->delete();
            foreach ($paths as $p) {
                Storage::disk('local')->delete($p);
            }
        });
    }

    /** Approve: books the expense; the payout ("payroll" or "bank") can be changed by the approver. $accounts: line id => account id */
    public function approve(ExpenseClaim $c, ?User $by, string $payout = 'payroll', array $accounts = [], ?string $note = null, ?string $date = null): ExpenseClaim
    {
        if ($c->status !== 'submitted') {
            throw ValidationException::withMessages(['status' => 'Only a submitted claim can be approved.']);
        }
        $date = Carbon::parse($date ?? now())->toDateString();
        $c->loadMissing(['lines', 'employee']);
        $std = TaxRate::query()->where('code', 'STD')->value('id');
        $payable = Account::system('claims_payable');
        $lines = [];
        foreach ($c->lines as $l) {
            $accountId = (int) ($accounts[$l->id] ?? $l->account_id ?: $this->defaultAccount($l->category));
            $l->update(['account_id' => $accountId]);
            $net = round($l->amount - $l->vat_amount, 2);
            $lines[] = ['account_id' => $accountId, 'debit' => $net, 'description' => $l->description, 'cost_centre_id' => $c->employee->effectiveCostCentreId(),
                'tax_rate_id' => $l->vat_amount > 0 ? $std : null];
            if ($l->vat_amount > 0) {
                $lines[] = ['account_id' => Account::system('vat_input')->id, 'debit' => $l->vat_amount, 'description' => 'VAT · '.$l->description,
                    'tax_rate_id' => $std, 'tax_base' => $net];
            }
        }
        $lines[] = ['account_id' => $payable->id, 'credit' => $c->total, 'description' => 'Expense claim '.$c->reference.' · '.$c->employee->name];

        return DB::transaction(function () use ($c, $by, $payout, $note, $date, $lines) {
            $event = 'approve-'.(JournalEntry::query()->where('source_type', ExpenseClaim::class)->where('source_id', $c->id)->count() + 1);
            $entry = $this->ledger->post(['date' => $date, 'reference' => $c->reference, 'memo' => 'Expense claim · '.$c->employee->name.' · '.$c->title,
                'source_event' => $event], $lines, $c, $by);
            $c->update(['status' => 'approved', 'payout' => $payout === 'bank' ? 'bank' : 'payroll', 'decided_by' => $by?->id, 'decided_at' => now(),
                'decision_note' => $note, 'journal_entry_id' => $entry->id]);
            if ($c->payout === 'payroll') {
                $input = app(InputQueue::class)->add($c->employee, self::SOURCE, $c->id, ['code' => 'EXPCLAIM', 'amount' => $c->total,
                    'effective_date' => $date, 'notes' => $c->reference.' '.$c->title, 'created_by' => $by?->id]);
                $c->update(['payroll_input_id' => $input->id]);
            }
            EssAccess::notifyEmployee($c->employee, 'Expense claim approved', $c->reference.' · R'.number_format($c->total, 2).' · '
                .($c->payout === 'payroll' ? 'paid with your next salary' : 'paid by bank transfer'), 'success', 'claims');

            return $c->fresh();
        });
    }

    public function defaultAccount(string $category): int
    {
        $code = ExpenseClaim::CATEGORIES[$category][1] ?? '6900';

        return (int) (Account::query()->where('code', $code)->value('id') ?: Account::query()->where('code', '6900')->value('id')
            ?: Account::query()->where('type', 'expense')->orderBy('code')->value('id'));
    }

    public function decline(ExpenseClaim $c, ?User $by, ?string $note = null): ExpenseClaim
    {
        if ($c->status !== 'submitted') {
            throw ValidationException::withMessages(['status' => 'Only a submitted claim can be declined.']);
        }
        $c->update(['status' => 'declined', 'decided_by' => $by?->id, 'decided_at' => now(), 'decision_note' => $note]);
        EssAccess::notifyEmployee($c->employee, 'Expense claim declined', $c->reference.($note ? ' — '.$note : ''), 'danger', 'claims');

        return $c->fresh();
    }

    /** Pay an approved claim straight from the bank (Dr 2370 / Cr bank). A claim waiting for payroll is taken out of the payroll first. */
    public function payByBank(ExpenseClaim $c, int $bankAccountId, string $date, ?User $by): ExpenseClaim
    {
        if ($c->status !== 'approved') {
            throw ValidationException::withMessages(['status' => 'Only an approved, unpaid claim can be paid.']);
        }

        return DB::transaction(function () use ($c, $bankAccountId, $date, $by) {
            if ($c->payroll_input_id) {
                app(InputQueue::class)->remove(self::SOURCE, $c->id);
            }
            $event = 'paid-'.(JournalEntry::query()->where('source_type', ExpenseClaim::class)->where('source_id', $c->id)->count() + 1);
            $entry = $this->ledger->post(['date' => $date, 'reference' => $c->reference, 'memo' => 'Expense claim paid · '.$c->employee->name, 'source_event' => $event], [
                ['account_id' => Account::system('claims_payable')->id, 'debit' => $c->total, 'description' => 'Expense claim '.$c->reference],
                ['account_id' => $bankAccountId, 'credit' => $c->total, 'description' => 'Expense claim '.$c->reference.' · '.$c->employee->name],
            ], $c, $by);
            $c->update(['status' => 'paid', 'payout' => 'bank', 'payment_entry_id' => $entry->id, 'payroll_input_id' => null, 'paid_at' => now()]);
            EssAccess::notifyEmployee($c->employee, 'Expense claim paid', $c->reference.' · R'.number_format($c->total, 2), 'success', 'claims');

            return $c->fresh();
        });
    }

    /** HR: undo an approval that hasn't been paid (voids the journal and takes it out of the payroll) — back to "submitted". */
    public function unapprove(ExpenseClaim $c): ExpenseClaim
    {
        if ($c->status !== 'approved') {
            throw ValidationException::withMessages(['status' => 'Only an approved, unpaid claim can be un-approved.']);
        }

        return DB::transaction(function () use ($c) {
            app(InputQueue::class)->remove(self::SOURCE, $c->id);
            if ($c->journal) {
                $this->ledger->void($c->journal);
            }
            $c->update(['status' => 'submitted', 'journal_entry_id' => null, 'payroll_input_id' => null, 'decided_by' => null, 'decided_at' => null]);

            return $c->fresh();
        });
    }

    /** Called by the payroll: claims in a finalised run are paid; reopening the run puts them back to approved. */
    public static function payrollFinalised(array $inputIds, bool $finalised): void
    {
        if (! $inputIds) {
            return;
        }
        ExpenseClaim::query()->whereIn('payroll_input_id', $inputIds)->where('status', $finalised ? 'approved' : 'paid')
            ->update($finalised ? ['status' => 'paid', 'paid_at' => now()] : ['status' => 'approved', 'paid_at' => null]);
    }
}
