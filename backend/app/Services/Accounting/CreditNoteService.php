<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Bill;
use App\Models\Accounting\CreditAllocation;
use App\Models\Accounting\CreditNote;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\TaxRate;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Credit notes. Approving posts the reverse of an invoice / bill:
 *   Customer: Dr income lines (net) / Dr VAT Output / Cr Accounts Receivable (total)
 *   Supplier: Dr Accounts Payable (total) / Cr expense lines (net) / Cr VAT Input
 * The credit is then applied to open invoices / bills of the same contact (no further posting: both sit in the
 * same control account) or refunded (a payment through the bank).
 */
class CreditNoteService
{
    public function __construct(private Ledger $ledger, private PaymentService $payments) {}

    public function save(CreditNote $cn, array $data, ?User $by): CreditNote
    {
        if ($cn->exists && $cn->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only draft credit notes can be edited. Void it and capture a new one.']);
        }
        [$rows, $sub, $vat, $total] = LineMath::compute($data['lines'] ?? []);

        return DB::transaction(function () use ($cn, $data, $rows, $sub, $vat, $total, $by) {
            $cn->fill([
                'kind' => $cn->kind ?: ($data['kind'] ?? 'customer'),
                'contact_id' => $data['contact_id'], 'date' => $data['date'], 'reference' => $data['reference'] ?? null,
                'reason' => $data['reason'] ?? null, 'notes' => $data['notes'] ?? null,
                'subtotal' => $sub, 'vat_total' => $vat, 'total' => $total,
            ]);
            foreach (['origin_type', 'origin_id', 'is_write_off'] as $k) {
                if (array_key_exists($k, $data)) {
                    $cn->{$k} = $data[$k];
                }
            }
            if (! $cn->exists) {
                $cn->status = 'draft';
                $cn->created_by = $by?->id;
            }
            $cn->save();
            if (! $cn->number) {
                $prefix = AccountingSetting::current()->credit_note_prefix ?: 'CN-';
                $cn->update(['number' => ($cn->kind === 'supplier' ? 'S' : '').$prefix.str_pad((string) $cn->id, 5, '0', STR_PAD_LEFT)]);
            }
            $cn->lines()->delete();
            $cn->lines()->createMany($rows);

            return $cn->fresh(['lines', 'contact']);
        });
    }

    public function approve(CreditNote $cn, ?User $by): CreditNote
    {
        if ($cn->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only drafts can be approved.']);
        }
        if ($cn->total <= 0) {
            throw ValidationException::withMessages(['lines' => 'A credit note needs a total above R0.00.']);
        }
        $cn->loadMissing(['lines', 'contact']);
        $customer = $cn->isCustomer();
        $control = Account::system($customer ? 'ar' : 'ap');
        $vatAccount = Account::system($customer ? 'vat_output' : 'vat_input');
        $lineSide = $customer ? 'debit' : 'credit';
        $controlSide = $customer ? 'credit' : 'debit';

        $lines = [['account_id' => $control->id, 'contact_id' => $cn->contact_id, $controlSide => $cn->total, 'description' => 'Credit note '.$cn->number]];
        foreach ($cn->lines as $l) {
            $lines[] = ['account_id' => $l->account_id, 'contact_id' => $cn->contact_id, 'tax_rate_id' => $l->tax_rate_id,
                'cost_centre_id' => $l->cost_centre_id, 'description' => $l->description, $lineSide => $l->line_total];
        }
        foreach ($cn->lines->where('vat_amount', '>', 0)->groupBy('tax_rate_id') as $rateId => $group) {
            // Negative tax base: the VAT report nets credit notes off the period's supplies / purchases.
            $lines[] = ['account_id' => $vatAccount->id, 'contact_id' => $cn->contact_id, 'tax_rate_id' => $rateId ?: null,
                'description' => 'VAT', $lineSide => round($group->sum('vat_amount'), 2), 'tax_base' => -round($group->sum('line_total'), 2)];
        }

        return DB::transaction(function () use ($cn, $lines, $by) {
            $entry = $this->ledger->post(
                ['date' => $cn->date, 'reference' => $cn->number, 'memo' => ($cn->is_write_off ? 'Bad debt written off ' : 'Credit note ').$cn->number.' — '.$cn->contact->name],
                $lines, $cn, $by
            );
            $cn->update(['journal_entry_id' => $entry->id, 'status' => 'open']);

            return $cn->fresh(['lines', 'contact']);
        });
    }

    /** Use (part of) the credit against an open invoice (customer) / bill (supplier) of the same contact. */
    public function apply(CreditNote $cn, Model $doc, float $amount, ?string $date, ?User $by): CreditAllocation
    {
        $expected = $cn->isCustomer() ? Invoice::class : Bill::class;
        if (! $doc instanceof $expected) {
            throw ValidationException::withMessages(['document' => $cn->isCustomer() ? 'Customer credit notes are applied to invoices.' : 'Supplier credit notes are applied to bills.']);
        }
        if ($doc->contact_id !== $cn->contact_id) {
            throw ValidationException::withMessages(['document' => 'The document belongs to a different contact.']);
        }
        if (! in_array($cn->status, ['open'], true)) {
            throw ValidationException::withMessages(['status' => 'Only approved credit notes with credit left can be applied.']);
        }
        if (! $doc->isOpen()) {
            throw ValidationException::withMessages(['document' => $doc->number.' is not awaiting payment.']);
        }
        $amount = round($amount, 2);
        $max = min($cn->remaining(), $doc->balanceDue());
        if ($amount <= 0 || $amount > $max + 0.004) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount between R0.01 and R'.number_format($max, 2).'.']);
        }

        return DB::transaction(function () use ($cn, $doc, $amount, $date, $by) {
            $a = $cn->allocations()->create([
                'document_type' => $doc::class, 'document_id' => $doc->id, 'amount' => $amount,
                'date' => $date ?: max(now()->toDateString(), $cn->date->toDateString()), 'created_by' => $by?->id,
            ]);
            $cn->refreshUsage();
            $doc->refreshPaymentStatus();

            return $a;
        });
    }

    public function unapply(CreditAllocation $a): void
    {
        if ($a->payment_id) {
            throw ValidationException::withMessages(['allocation' => 'This is a refund: void the refund payment instead.']);
        }
        DB::transaction(function () use ($a) {
            $cn = $a->creditNote;
            $doc = $a->document;
            $a->delete();
            $cn->refreshUsage();
            $doc?->refreshPaymentStatus();
        });
    }

    /** Pay the remaining credit back (customer) or receive it back from the supplier. */
    public function refund(CreditNote $cn, array $data, ?User $by): CreditAllocation
    {
        if ($cn->status !== 'open') {
            throw ValidationException::withMessages(['status' => 'Only approved credit notes with credit left can be refunded.']);
        }
        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0 || $amount > $cn->remaining() + 0.004) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount between R0.01 and R'.number_format($cn->remaining(), 2).'.']);
        }
        $customer = $cn->isCustomer();

        return DB::transaction(function () use ($cn, $data, $amount, $customer, $by) {
            $payment = $this->payments->record([
                'direction' => $customer ? 'made' : 'received', 'bank_account_id' => $data['bank_account_id'], 'date' => $data['date'],
                'contact_id' => $cn->contact_id, 'method' => $data['method'] ?? 'eft', 'reference' => ($data['reference'] ?? null) ?: $cn->number,
                'memo' => 'Refund of credit note '.$cn->number,
                'lines' => [['account_id' => Account::systemId($customer ? 'ar' : 'ap'), 'amount' => $amount, 'description' => 'Refund — '.$cn->number]],
            ], $by);
            $a = $cn->allocations()->create(['payment_id' => $payment->id, 'amount' => $amount, 'date' => $data['date'], 'created_by' => $by?->id]);
            $cn->refreshUsage();

            return $a;
        });
    }

    public function void(CreditNote $cn): CreditNote
    {
        if ($cn->status === 'void') {
            return $cn;
        }
        if ($cn->allocations()->exists()) {
            throw ValidationException::withMessages(['status' => 'Remove its applications to documents (and void refunds) first.']);
        }

        return DB::transaction(function () use ($cn) {
            if ($cn->journal) {
                $this->ledger->void($cn->journal);
            }
            $cn->update(['status' => 'void']);

            return $cn;
        });
    }

    /** Prefill a credit note from an invoice / bill (same lines, same contact). */
    public static function fromDocument(Model $doc): array
    {
        $doc->loadMissing('lines');

        return [
            'contact_id' => $doc->contact_id, 'date' => now()->toDateString(), 'reference' => $doc->number,
            'reason' => 'Credit against '.$doc->number,
            'lines' => $doc->lines->map(fn ($l) => [
                'account_id' => $l->account_id, 'tax_rate_id' => $l->tax_rate_id, 'cost_centre_id' => $l->cost_centre_id,
                'description' => $l->description, 'quantity' => $l->quantity, 'unit_price' => $l->unit_price, 'discount_percent' => 0,
            ])->all(),
        ];
    }

    /** Write off (part of) an unpaid invoice as a bad debt: a credit note to Bad Debts, applied to the invoice. */
    public function writeOff(Invoice $invoice, float $amount, string $date, ?string $reason, ?User $by): CreditNote
    {
        if (! $invoice->isOpen()) {
            throw ValidationException::withMessages(['invoice' => 'Only invoices awaiting payment can be written off.']);
        }
        $amount = round($amount, 2);
        if ($amount <= 0 || $amount > $invoice->balanceDue() + 0.004) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount between R0.01 and R'.number_format($invoice->balanceDue(), 2).'.']);
        }
        if (Carbon::parse($date)->lt($invoice->date)) {
            throw ValidationException::withMessages(['date' => 'The write-off cannot be dated before the invoice.']);
        }

        return DB::transaction(function () use ($invoice, $amount, $date, $reason, $by) {
            $cn = $this->save(new CreditNote(['kind' => 'customer']), [
                'contact_id' => $invoice->contact_id, 'date' => $date, 'reference' => $invoice->number,
                'reason' => $reason ?: 'Bad debt written off', 'is_write_off' => true,
                'lines' => [['account_id' => Account::systemId('bad_debts'), 'description' => 'Bad debt written off — '.$invoice->number,
                    'quantity' => 1, 'unit_price' => $amount, 'tax_rate_id' => TaxRate::query()->where('code', 'NONE')->value('id')]],
            ], $by);
            $cn = $this->approve($cn, $by);
            $this->apply($cn, $invoice->fresh(), $amount, $date, $by);

            return $cn->fresh();
        });
    }
}
