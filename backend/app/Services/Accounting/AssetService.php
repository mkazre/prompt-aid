<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AssetDepreciation;
use App\Models\Accounting\FixedAsset;
use App\Models\Accounting\JournalEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fixed asset register.
 *  - Acquisition: usually already in the books through a bill / payment coded to the asset account. Optionally the
 *    register posts it (Dr asset / Cr the account it was paid from or Opening Balance Equity for take-on).
 *  - Depreciation: one journal per month for all assets (Dr depreciation expense / Cr accumulated depreciation).
 *    Straight line: (cost − residual) / useful life. Reducing balance: book value × rate / 12. Never below residual.
 *  - Disposal: removes cost + accumulated depreciation, books proceeds and the profit or loss on disposal.
 */
class AssetService
{
    public function __construct(private Ledger $ledger) {}

    public function save(FixedAsset $a, array $data, ?User $by): FixedAsset
    {
        if ($a->exists && $a->status === 'disposed') {
            throw ValidationException::withMessages(['status' => 'Disposed assets can no longer be edited.']);
        }
        $method = $data['method'] ?? 'straight_line';
        if ($method === 'straight_line' && (int) ($data['useful_life_months'] ?? 0) < 1) {
            throw ValidationException::withMessages(['useful_life_months' => 'Enter the useful life in months (e.g. 36 for 3 years).']);
        }
        if ($method === 'reducing_balance' && (float) ($data['rate_percent'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['rate_percent' => 'Enter the yearly depreciation rate (e.g. 25%).']);
        }
        if ((float) ($data['residual_value'] ?? 0) > (float) $data['cost']) {
            throw ValidationException::withMessages(['residual_value' => 'The residual value cannot be more than the cost.']);
        }
        $hasRuns = $a->exists && $a->depreciations()->exists();
        if ($hasRuns && (round((float) $data['cost'], 2) !== round($a->cost, 2) || ($data['depreciation_start'] ?? null) !== $a->depreciation_start?->toDateString())) {
            throw ValidationException::withMessages(['cost' => 'Depreciation has already been posted for this asset: undo those runs before changing its cost or start date.']);
        }

        return DB::transaction(function () use ($a, $data, $method, $by) {
            $a->fill([
                'name' => $data['name'], 'description' => $data['description'] ?? null, 'serial_number' => $data['serial_number'] ?? null,
                'location' => $data['location'] ?? null, 'asset_account_id' => $data['asset_account_id'],
                'accumulated_account_id' => $data['accumulated_account_id'] ?? Account::systemId('accumulated_depreciation'),
                'expense_account_id' => $data['expense_account_id'] ?? Account::systemId('depreciation'),
                'cost_centre_id' => $data['cost_centre_id'] ?? null, 'supplier_id' => $data['supplier_id'] ?? null, 'bill_id' => $data['bill_id'] ?? null,
                'purchase_date' => $data['purchase_date'], 'cost' => round((float) $data['cost'], 2),
                'residual_value' => round((float) ($data['residual_value'] ?? 0), 2), 'method' => $method,
                'useful_life_months' => $method === 'straight_line' ? (int) $data['useful_life_months'] : ($data['useful_life_months'] ?? null),
                'rate_percent' => $method === 'reducing_balance' ? (float) $data['rate_percent'] : null,
                'depreciation_start' => $data['depreciation_start'] ?? $data['purchase_date'],
                'opening_accumulated' => round((float) ($data['opening_accumulated'] ?? 0), 2), 'notes' => $data['notes'] ?? null,
            ]);
            if (! $a->exists) {
                $a->created_by = $by?->id;
            }
            $a->save();
            if (! $a->number) {
                $a->update(['number' => 'FA-'.str_pad((string) $a->id, 4, '0', STR_PAD_LEFT)]);
            }
            // Optional: post the acquisition from here (take-on of existing assets or a cash purchase not captured elsewhere).
            if (! empty($data['post_acquisition_from']) && ! $a->acquisition_journal_id) {
                $lines = [
                    ['account_id' => $a->asset_account_id, 'debit' => $a->cost, 'description' => $a->number.' '.$a->name, 'cost_centre_id' => $a->cost_centre_id],
                    ['account_id' => (int) $data['post_acquisition_from'], 'credit' => round($a->cost - $a->opening_accumulated, 2), 'description' => $a->number.' '.$a->name],
                ];
                if ($a->opening_accumulated > 0) {
                    $lines[] = ['account_id' => $a->accumulated_account_id, 'credit' => $a->opening_accumulated, 'description' => 'Depreciation to date — '.$a->number];
                }
                $entry = $this->ledger->post(['date' => $a->purchase_date, 'reference' => $a->number, 'memo' => 'Fixed asset '.$a->number.' — '.$a->name], $lines, $a, $by);
                $a->update(['acquisition_journal_id' => $entry->id]);
            }

            return $a->fresh();
        });
    }

    /** Depreciation for one asset in one month (0 if not due). */
    public function monthlyAmount(FixedAsset $a, string $period): float
    {
        if ($a->method === 'none' || $a->status === 'disposed') {
            return 0;
        }
        $month = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfMonth();
        if ($month->lt($a->depreciation_start->copy()->startOfMonth())) {
            return 0;
        }
        $prev = $month->copy()->subMonth()->format('Y-m');
        $depreciable = round($a->cost - $a->residual_value - $a->accumulated($prev), 2);
        if ($depreciable <= 0) {
            return 0;
        }
        $amount = $a->method === 'reducing_balance'
            ? round($a->bookValue($prev) * (float) $a->rate_percent / 100 / 12, 2)
            : round(($a->cost - $a->residual_value) / max(1, (int) $a->useful_life_months), 2);

        return min($amount, $depreciable);
    }

    /** Post depreciation for every month up to and including $period that has not been posted yet. */
    public function run(string $period, ?User $by): array
    {
        $target = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfMonth();
        $assets = FixedAsset::query()->where('status', 'active')->where('method', '!=', 'none')->get();
        if ($assets->isEmpty()) {
            return ['months' => 0, 'total' => 0];
        }
        $first = $assets->min(fn ($a) => $a->depreciation_start->copy()->startOfMonth());
        $months = 0;
        $total = 0;
        for ($m = Carbon::parse($first); $m->lte($target); $m->addMonth()) {
            $p = $m->format('Y-m');
            $lock = $this->ledger->firstOpenDate();
            if ($lock && $m->copy()->endOfMonth()->lt($lock)) {
                continue; // locked months are never touched
            }
            [$posted, $amount] = $this->postMonth($assets, $p, $by);
            $months += $posted ? 1 : 0;
            $total += $amount;
        }

        return ['months' => $months, 'total' => round($total, 2)];
    }

    private function postMonth($assets, string $period, ?User $by): array
    {
        $rows = [];
        foreach ($assets as $a) {
            if (AssetDepreciation::query()->where('fixed_asset_id', $a->id)->where('period', $period)->exists()) {
                continue;
            }
            $amt = $this->monthlyAmount($a->fresh(), $period);
            if ($amt > 0) {
                $rows[] = [$a, $amt];
            }
        }
        if (! $rows) {
            return [false, 0];
        }
        $date = Carbon::createFromFormat('Y-m-d', $period.'-01')->endOfMonth()->toDateString();

        return DB::transaction(function () use ($rows, $period, $date, $by) {
            $lines = [];
            foreach ($rows as [$a, $amt]) {
                $lines[] = ['account_id' => $a->expense_account_id, 'debit' => $amt, 'description' => $a->number.' '.$a->name, 'cost_centre_id' => $a->cost_centre_id];
                $lines[] = ['account_id' => $a->accumulated_account_id, 'credit' => $amt, 'description' => $a->number.' '.$a->name];
            }
            // A voided earlier run leaves its (type, id, event) behind: give each re-run its own event.
            $event = 'run-'.(JournalEntry::query()->where('source_type', JournalEntry::SOURCE_DEPRECIATION)->where('source_id', (int) str_replace('-', '', $period))->count() + 1);
            $entry = $this->ledger->post([
                'date' => $date, 'reference' => 'DEP '.$period, 'memo' => 'Depreciation — '.Carbon::parse($date)->format('F Y'),
                'source_type' => JournalEntry::SOURCE_DEPRECIATION, 'source_id' => (int) str_replace('-', '', $period), 'source_event' => $event,
            ], $lines, null, $by);
            $sum = 0;
            foreach ($rows as [$a, $amt]) {
                AssetDepreciation::query()->create(['fixed_asset_id' => $a->id, 'period' => $period, 'amount' => $amt, 'journal_entry_id' => $entry->id]);
                $sum += $amt;
            }

            return [true, $sum];
        });
    }

    /** Undo the most recent depreciation month (voids its journal). */
    public function undoLast(): ?string
    {
        $last = AssetDepreciation::query()->orderByDesc('period')->value('period');
        if (! $last) {
            return null;
        }
        DB::transaction(function () use ($last) {
            $journalIds = AssetDepreciation::query()->where('period', $last)->pluck('journal_entry_id')->filter()->unique();
            foreach (JournalEntry::query()->whereIn('id', $journalIds)->get() as $je) {
                $this->ledger->void($je);
            }
            AssetDepreciation::query()->where('period', $last)->delete();
        });

        return $last;
    }

    /** Sell / scrap: Dr bank (proceeds) + Dr accumulated depreciation / Cr asset cost; difference to profit/loss on disposal. */
    public function dispose(FixedAsset $a, array $data, ?User $by): FixedAsset
    {
        if ($a->status === 'disposed') {
            throw ValidationException::withMessages(['status' => 'Already disposed.']);
        }
        $date = Carbon::parse($data['date']);
        if ($date->lt($a->purchase_date)) {
            throw ValidationException::withMessages(['date' => 'The disposal date cannot be before the purchase date.']);
        }
        $later = $a->depreciations()->where('period', '>', $date->format('Y-m'))->exists();
        if ($later) {
            throw ValidationException::withMessages(['date' => 'Depreciation is posted after this date: undo those months first.']);
        }
        $proceeds = round((float) ($data['proceeds'] ?? 0), 2);
        if ($proceeds > 0 && empty($data['bank_account_id'])) {
            throw ValidationException::withMessages(['bank_account_id' => 'Choose the account the proceeds were paid into.']);
        }
        $accumulated = $a->accumulated();
        $gain = round($proceeds - ($a->cost - $accumulated), 2);

        return DB::transaction(function () use ($a, $data, $date, $proceeds, $accumulated, $gain, $by) {
            $lines = [['account_id' => $a->asset_account_id, 'credit' => $a->cost, 'description' => 'Cost — '.$a->number]];
            if ($accumulated > 0) {
                $lines[] = ['account_id' => $a->accumulated_account_id, 'debit' => $accumulated, 'description' => 'Accumulated depreciation — '.$a->number];
            }
            if ($proceeds > 0) {
                $lines[] = ['account_id' => (int) $data['bank_account_id'], 'debit' => $proceeds, 'description' => 'Proceeds — '.$a->number];
            }
            if (abs($gain) >= 0.005) {
                $lines[] = ['account_id' => Account::systemId('asset_disposal'), $gain > 0 ? 'credit' : 'debit' => abs($gain),
                    'description' => ($gain > 0 ? 'Profit' : 'Loss').' on disposal — '.$a->number];
            }
            $entry = $this->ledger->post([
                'date' => $date->toDateString(), 'reference' => $a->number, 'memo' => 'Disposal of '.$a->number.' — '.$a->name,
                'source_event' => 'disposal',
            ], $lines, $a, $by);
            $a->update(['status' => 'disposed', 'disposed_on' => $date->toDateString(), 'disposal_proceeds' => $proceeds, 'disposal_journal_id' => $entry->id]);

            return $a->fresh();
        });
    }

    /** Register as at a date: cost, accumulated depreciation and book value per asset. */
    public function register(string $asAt): array
    {
        $period = Carbon::parse($asAt)->format('Y-m');
        $rows = FixedAsset::query()->with('assetAccount')->where('purchase_date', '<=', $asAt)->orderBy('asset_account_id')->orderBy('number')->get()
            ->filter(fn ($a) => ! $a->disposed_on || $a->disposed_on->gt(Carbon::parse($asAt)))
            ->map(fn ($a) => [
                'id' => $a->id, 'number' => $a->number, 'name' => $a->name, 'category' => $a->assetAccount?->name,
                'purchase_date' => $a->purchase_date->toDateString(), 'method' => FixedAsset::METHODS[$a->method] ?? $a->method,
                'cost' => $a->cost, 'accumulated' => $a->accumulated($period), 'book_value' => $a->bookValue($period),
            ])->values();

        return ['as_at' => $asAt, 'rows' => $rows, 'totals' => [
            'cost' => round($rows->sum('cost'), 2), 'accumulated' => round($rows->sum('accumulated'), 2), 'book_value' => round($rows->sum('book_value'), 2),
        ]];
    }
}
