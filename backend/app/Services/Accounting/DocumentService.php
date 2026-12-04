<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Bill;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\TaxRate;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Invoices (receivables) and bills (payables). Drafts don't touch the ledger; approving posts:
 *   Invoice: Dr Accounts Receivable (total) / Cr income lines (net) / Cr VAT Output
 *   Bill:    Dr expense lines (net) / Dr VAT Input / Cr Accounts Payable (total)
 *
 * Future Sales / CRM modules create documents through save() with origin_type/origin_id set, so the books always
 * know which sale or deal an invoice came from.
 */
class DocumentService
{
    public function __construct(private Ledger $ledger) {}

    /**
     * @param  Invoice|Bill  $doc  (new or existing)
     * @param  array{contact_id:int, date:string, due_date:string, reference?:?string, notes?:?string, origin_type?:?string, origin_id?:?int,
     *               lines:array<int, array{account_id:int, description:string, quantity:float, unit_price:float, tax_rate_id?:?int, contact_id?:?int}>}  $data
     */
    public function save(Model $doc, array $data, ?User $by): Model
    {
        if ($doc->exists && in_array($doc->status, ['paid', 'void'], true)) {
            throw ValidationException::withMessages(['status' => 'Paid or voided documents can no longer be edited.']);
        }
        if (empty($data['lines'])) {
            throw ValidationException::withMessages(['lines' => 'Add at least one line.']);
        }
        $rates = TaxRate::query()->get()->keyBy('id');
        $lines = [];
        $subtotal = 0;
        $vat = 0;
        foreach (array_values($data['lines']) as $i => $l) {
            if (empty($l['account_id'])) {
                throw ValidationException::withMessages(["lines.$i.account_id" => 'Choose an account for every line.']);
            }
            $net = Ledger::cents(round((float) ($l['quantity'] ?? 1) * (float) ($l['unit_price'] ?? 0), 2));
            $rate = $rates->get($l['tax_rate_id'] ?? 0)?->rate ?? 0;
            $tax = (int) round($net * $rate / 100);
            $subtotal += $net;
            $vat += $tax;
            $lines[] = [
                'account_id' => (int) $l['account_id'], 'tax_rate_id' => ! empty($l['tax_rate_id']) ? (int) $l['tax_rate_id'] : null,
                'description' => mb_substr((string) ($l['description'] ?? ''), 0, 255) ?: '—', 'quantity' => (float) ($l['quantity'] ?? 1),
                'unit_price' => (float) ($l['unit_price'] ?? 0), 'line_total' => $net / 100, 'vat_amount' => $tax / 100, 'position' => $i,
                'contact_id' => ! empty($l['contact_id']) ? (int) $l['contact_id'] : null,
                'cost_centre_id' => ! empty($l['cost_centre_id']) ? (int) $l['cost_centre_id'] : null,
            ];
        }
        $total = ($subtotal + $vat) / 100;
        if ($total < 0) {
            throw ValidationException::withMessages(['lines' => 'The total cannot be negative. Use a credit note (a negative journal) instead.']);
        }
        $settled = $doc->exists ? (float) $doc->amount_paid + (float) $doc->amount_credited : 0;
        if ($doc->exists && $total + 0.004 < $settled) {
            throw ValidationException::withMessages(['lines' => 'The new total is less than what has already been paid or credited (R'.number_format($settled, 2).').']);
        }

        return DB::transaction(function () use ($doc, $data, $lines, $subtotal, $vat, $total, $by) {
            $wasPosted = $doc->exists && $doc->status !== 'draft';
            $doc->fill([
                'contact_id' => $data['contact_id'], 'date' => $data['date'], 'due_date' => $data['due_date'],
                'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null,
                'subtotal' => $subtotal / 100, 'vat_total' => $vat / 100, 'total' => $total,
            ]);
            foreach (['origin_type', 'origin_id'] as $k) {
                if (array_key_exists($k, $data)) {
                    $doc->{$k} = $data[$k];
                }
            }
            if (! $doc->exists) {
                $doc->created_by = $by?->id;
                $doc->status = 'draft';
            }
            $doc->save();
            if (! $doc->number) {
                $prefix = $doc instanceof Invoice ? (AccountingSetting::current()->invoice_prefix ?: 'INV-') : 'BILL-';
                $doc->update(['number' => $prefix.str_pad((string) $doc->id, 5, '0', STR_PAD_LEFT)]);
            }
            $doc->lines()->delete();
            $doc->lines()->createMany($lines);

            // Editing an approved document re-posts it so the ledger always matches the document.
            if ($wasPosted) {
                if ($doc->journal) {
                    $this->ledger->void($doc->journal);
                }
                $this->postDocument($doc->fresh(['lines', 'contact']), $by);
                $doc->refresh()->refreshPaymentStatus();
            }

            return $doc->fresh(['lines', 'contact']);
        });
    }

    public function approve(Model $doc, ?User $by): Model
    {
        if ($doc->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only drafts can be approved.']);
        }

        return DB::transaction(function () use ($doc, $by) {
            $this->postDocument($doc->load(['lines', 'contact']), $by);
            $doc->update(['status' => 'approved']);
            $doc->refreshPaymentStatus();

            return $doc->fresh(['lines', 'contact']);
        });
    }

    public function void(Model $doc): Model
    {
        if ($doc->status === 'void') {
            return $doc;
        }
        if ($doc->amount_paid > 0 || $doc->amount_credited > 0) {
            throw ValidationException::withMessages(['status' => 'Void the payments and credit notes applied to this document first.']);
        }

        return DB::transaction(function () use ($doc) {
            if ($doc->journal) {
                $this->ledger->void($doc->journal);
            }
            $doc->update(['status' => 'void']);

            return $doc->fresh(['lines', 'contact']);
        });
    }

    private function postDocument(Model $doc, ?User $by): void
    {
        $isInvoice = $doc instanceof Invoice;
        $control = Account::system($isInvoice ? 'ar' : 'ap');
        $vatAccount = Account::system($isInvoice ? 'vat_output' : 'vat_input');
        $side = $isInvoice ? 'credit' : 'debit';   // side the document's lines go on
        $other = $isInvoice ? 'debit' : 'credit';
        $label = $isInvoice ? 'Invoice ' : 'Bill ';

        if ((float) $doc->total <= 0) {
            throw ValidationException::withMessages(['lines' => 'A document needs a total above R0.00 before it can be approved.']);
        }

        $lines = [[
            'account_id' => $control->id, 'contact_id' => $doc->contact_id, $other => $doc->total,
            'description' => $label.$doc->number,
        ]];
        foreach ($doc->lines as $l) {
            $lines[] = ['account_id' => $l->account_id, 'contact_id' => $l->contact_id ?? $doc->contact_id, 'tax_rate_id' => $l->tax_rate_id,
                'cost_centre_id' => $l->cost_centre_id, 'description' => $l->description, $side => $l->line_total];
        }
        // One VAT line per rate so the VAT report can show the base each rate applied to.
        foreach ($doc->lines->where('vat_amount', '>', 0)->groupBy('tax_rate_id') as $rateId => $group) {
            $lines[] = ['account_id' => $vatAccount->id, 'contact_id' => $doc->contact_id, 'tax_rate_id' => $rateId ?: null,
                'description' => 'VAT', $side => round($group->sum('vat_amount'), 2), 'tax_base' => round($group->sum('line_total'), 2)];
        }

        $entry = $this->ledger->post(
            ['date' => $doc->date, 'reference' => $doc->number, 'memo' => $label.$doc->number.' — '.$doc->contact->name],
            $lines, $doc, $by
        );
        $doc->update(['journal_entry_id' => $entry->id]);
    }

    public static function modelFor(string $kind): string
    {
        return $kind === 'bill' ? Bill::class : Invoice::class;
    }
}
