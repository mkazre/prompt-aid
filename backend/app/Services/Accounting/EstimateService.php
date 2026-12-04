<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Bill;
use App\Models\Accounting\Estimate;
use App\Models\Accounting\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Quotes and purchase orders: draft → sent → accepted → converted (to an invoice / bill). Nothing posts until converted. */
class EstimateService
{
    public function __construct(private DocumentService $documents) {}

    public function save(Estimate $e, array $data, ?User $by): Estimate
    {
        if ($e->exists && in_array($e->status, ['converted', 'void'], true)) {
            throw ValidationException::withMessages(['status' => 'Converted or voided documents can no longer be edited.']);
        }
        [$rows, $sub, $vat, $total] = LineMath::compute($data['lines'] ?? [], false);

        return DB::transaction(function () use ($e, $data, $rows, $sub, $vat, $total, $by) {
            $e->fill([
                'kind' => $e->kind ?: ($data['kind'] ?? 'quote'),
                'contact_id' => $data['contact_id'], 'date' => $data['date'], 'expiry_date' => $data['expiry_date'] ?? null,
                'reference' => $data['reference'] ?? null, 'title' => $data['title'] ?? null,
                'notes' => $data['notes'] ?? null, 'terms' => $data['terms'] ?? null,
                'subtotal' => $sub, 'vat_total' => $vat, 'total' => $total,
            ]);
            foreach (['origin_type', 'origin_id'] as $k) {
                if (array_key_exists($k, $data)) {
                    $e->{$k} = $data[$k];
                }
            }
            if (! $e->exists) {
                $e->status = 'draft';
                $e->created_by = $by?->id;
            }
            $e->save();
            if (! $e->number) {
                $s = AccountingSetting::current();
                $prefix = $e->kind === 'purchase_order' ? ($s->po_prefix ?: 'PO-') : ($s->quote_prefix ?: 'QUO-');
                $e->update(['number' => $prefix.str_pad((string) $e->id, 5, '0', STR_PAD_LEFT)]);
            }
            $e->lines()->delete();
            $e->lines()->createMany($rows);

            return $e->fresh(['lines', 'contact']);
        });
    }

    public function setStatus(Estimate $e, string $status): Estimate
    {
        if (! in_array($status, ['draft', 'sent', 'accepted', 'declined', 'void'], true)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }
        if ($e->status === 'converted') {
            throw ValidationException::withMessages(['status' => 'This has already been converted to an '.($e->isQuote() ? 'invoice' : 'bill').'.']);
        }
        $e->update(['status' => $status]);

        return $e;
    }

    /** Quote → draft invoice; purchase order → draft bill. Every line needs an account by now. */
    public function convert(Estimate $e, ?User $by, ?string $date = null): Invoice|Bill
    {
        if (in_array($e->status, ['converted', 'void', 'declined'], true)) {
            throw ValidationException::withMessages(['status' => 'Only open '.($e->isQuote() ? 'quotes' : 'purchase orders').' can be converted.']);
        }
        $e->loadMissing('lines');
        foreach ($e->lines as $i => $l) {
            if (! $l->account_id) {
                throw ValidationException::withMessages(["lines.$i.account_id" => 'Choose an account on every line (edit it first): line '.($i + 1).' "'.$l->description.'".']);
            }
        }
        $date = $date ?: now()->toDateString();
        $due = now()->parse($date)->addDays((int) AccountingSetting::current()->invoice_due_days)->toDateString();

        return DB::transaction(function () use ($e, $by, $date, $due) {
            $doc = $this->documents->save($e->isQuote() ? new Invoice : new Bill, [
                'contact_id' => $e->contact_id, 'date' => $date, 'due_date' => $due,
                'reference' => $e->reference ?: $e->number, 'notes' => $e->notes,
                'origin_type' => Estimate::class, 'origin_id' => $e->id,
                'lines' => $e->lines->map(fn ($l) => [
                    'account_id' => $l->account_id, 'tax_rate_id' => $l->tax_rate_id, 'cost_centre_id' => $l->cost_centre_id,
                    'description' => $l->description.($l->discount_percent > 0 ? ' (less '.rtrim(rtrim(number_format($l->discount_percent, 2), '0'), '.').'% discount)' : ''),
                    // Discount folded into the price so the invoice total matches the quote.
                    'quantity' => $l->discount_percent > 0 ? 1 : $l->quantity,
                    'unit_price' => $l->discount_percent > 0 ? $l->line_total : $l->unit_price,
                ])->all(),
            ], $by);
            $e->update(['status' => 'converted', 'converted_type' => $doc::class, 'converted_id' => $doc->id]);

            return $doc;
        });
    }

    public function duplicate(Estimate $e, ?User $by): Estimate
    {
        $e->loadMissing('lines');
        $days = (int) AccountingSetting::current()->quote_valid_days ?: 30;

        return $this->save(new Estimate(['kind' => $e->kind]), [
            'contact_id' => $e->contact_id, 'date' => now()->toDateString(), 'expiry_date' => now()->addDays($days)->toDateString(),
            'reference' => $e->reference, 'title' => $e->title, 'notes' => $e->notes, 'terms' => $e->terms,
            'lines' => $e->lines->map(fn ($l) => $l->only(['account_id', 'tax_rate_id', 'cost_centre_id', 'description', 'quantity', 'unit_price', 'discount_percent']))->all(),
        ], $by);
    }
}
