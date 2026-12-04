<?php

namespace App\Services\Accounting;

use App\Models\Accounting\TaxRate;
use Illuminate\Validation\ValidationException;

/** Turns form lines (qty × unit price, less discount %, plus VAT) into stored line rows + totals, in cents. */
class LineMath
{
    /**
     * @param  array<int, array{account_id?:?int, description?:?string, quantity?:float, unit_price?:float, discount_percent?:float, tax_rate_id?:?int, cost_centre_id?:?int}>  $lines
     * @return array{0: array<int, array>, 1: float, 2: float, 3: float}  [rows, subtotal, vat, total]
     */
    public static function compute(array $lines, bool $requireAccount = true): array
    {
        if (empty($lines)) {
            throw ValidationException::withMessages(['lines' => 'Add at least one line.']);
        }
        $rates = TaxRate::query()->get()->keyBy('id');
        $rows = [];
        $sub = 0;
        $vat = 0;
        foreach (array_values($lines) as $i => $l) {
            if ($requireAccount && empty($l['account_id'])) {
                throw ValidationException::withMessages(["lines.$i.account_id" => 'Choose an account for every line.']);
            }
            $disc = min(max((float) ($l['discount_percent'] ?? 0), 0), 100);
            $gross = (float) ($l['quantity'] ?? 1) * (float) ($l['unit_price'] ?? 0);
            $net = Ledger::cents(round($gross * (1 - $disc / 100), 2));
            $rate = $rates->get($l['tax_rate_id'] ?? 0)?->rate ?? 0;
            $tax = (int) round($net * $rate / 100);
            $sub += $net;
            $vat += $tax;
            $rows[] = [
                'account_id' => ! empty($l['account_id']) ? (int) $l['account_id'] : null,
                'tax_rate_id' => ! empty($l['tax_rate_id']) ? (int) $l['tax_rate_id'] : null,
                'cost_centre_id' => ! empty($l['cost_centre_id']) ? (int) $l['cost_centre_id'] : null,
                'description' => mb_substr((string) ($l['description'] ?? ''), 0, 255) ?: '—',
                'quantity' => (float) ($l['quantity'] ?? 1), 'unit_price' => (float) ($l['unit_price'] ?? 0), 'discount_percent' => $disc,
                'line_total' => $net / 100, 'vat_amount' => $tax / 100, 'position' => $i,
            ];
        }
        if ($sub + $vat < 0) {
            throw ValidationException::withMessages(['lines' => 'The total cannot be negative.']);
        }

        return [$rows, $sub / 100, $vat / 100, ($sub + $vat) / 100];
    }
}
