<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Bill;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\CostCentre;
use App\Models\Accounting\CreditNote;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\JournalLine;
use App\Models\Accounting\TaxRate;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Financial statements computed live from posted journal lines (voided entries excluded).
 * Amounts are "natural" balances: positive in the account's normal direction.
 */
class Reports
{
    public const GROUPS = [
        'asset' => ['Current assets' => ['bank', 'receivable', 'current_asset', 'vat_input'], 'Non-current assets' => ['fixed_asset']],
        'liability' => ['Current liabilities' => ['payable', 'current_liability', 'vat_output'], 'Non-current liabilities' => ['long_term_liability']],
    ];

    /**
     * Sum of debits − credits per account for posted entries with $from ≤ date ≤ $to (either bound optional).
     * $excludeClosing leaves out year-end closing journals (so a closed year's P&L still shows its income & expenses).
     * $costCentre: null = all, 0 = lines without a cost centre, id = that cost centre.
     */
    public function movements(?string $from, ?string $to, bool $excludeClosing = false, ?int $costCentre = null): Collection
    {
        return JournalLine::query()
            ->join('acc_journal_entries as je', 'je.id', '=', 'acc_journal_lines.journal_entry_id')
            ->where('je.status', 'posted')
            ->when($from, fn ($q) => $q->where('je.date', '>=', $from))
            ->when($to, fn ($q) => $q->where('je.date', '<=', $to))
            ->when($excludeClosing, fn ($q) => $q->where(fn ($w) => $w->whereNull('je.source_type')->orWhere('je.source_type', '!=', JournalEntry::SOURCE_YEAR_END)))
            ->when($costCentre === 0, fn ($q) => $q->whereNull('acc_journal_lines.cost_centre_id'))
            ->when($costCentre > 0, fn ($q) => $q->where('acc_journal_lines.cost_centre_id', $costCentre))
            ->groupBy('acc_journal_lines.account_id')
            ->select('acc_journal_lines.account_id', DB::raw('SUM(acc_journal_lines.debit) as dr'), DB::raw('SUM(acc_journal_lines.credit) as cr'))
            ->get()->keyBy('account_id')
            ->map(fn ($r) => round((float) $r->dr - (float) $r->cr, 2));
    }

    private function natural(Account $a, float $debitMinusCredit): float
    {
        return round($a->isDebitNormal() ? $debitMinusCredit : -$debitMinusCredit, 2);
    }

    private ?Collection $accountsCache = null;

    private function accounts(): Collection
    {
        return $this->accountsCache ??= Account::query()->orderBy('code')->get();
    }

    public function trialBalance(string $asAt): array
    {
        $m = $this->movements(null, $asAt);
        $rows = $this->accounts()->filter(fn ($a) => abs($m[$a->id] ?? 0) >= 0.005)->map(fn ($a) => [
            'account_id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type,
            'debit' => max($m[$a->id], 0), 'credit' => max(-$m[$a->id], 0),
        ])->values();

        return [
            'as_at' => $asAt, 'rows' => $rows,
            'total_debit' => round($rows->sum('debit'), 2), 'total_credit' => round($rows->sum('credit'), 2),
        ];
    }

    public function profitAndLoss(string $from, string $to, bool $compare = false, ?int $costCentre = null): array
    {
        $current = $this->plFor($from, $to, $costCentre);
        if (! $compare) {
            return $current + ['from' => $from, 'to' => $to];
        }
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        $pTo = Carbon::parse($from)->subDay();
        $pFrom = $pTo->copy()->subDays($days - 1);
        $previous = $this->plFor($pFrom->toDateString(), $pTo->toDateString(), $costCentre);

        return $current + ['from' => $from, 'to' => $to, 'previous' => $previous + ['from' => $pFrom->toDateString(), 'to' => $pTo->toDateString()]];
    }

    private function plFor(string $from, string $to, ?int $costCentre = null): array
    {
        $m = $this->movements($from, $to, true, $costCentre);
        $section = function (array $subtypes) use ($m) {
            $rows = $this->accounts()->whereIn('subtype', $subtypes)->map(fn ($a) => [
                'account_id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'amount' => $this->natural($a, $m[$a->id] ?? 0),
            ])->filter(fn ($r) => abs($r['amount']) >= 0.005)->values();

            return ['rows' => $rows, 'total' => round($rows->sum('amount'), 2)];
        };
        $income = $section(['revenue']);
        $cos = $section(['cost_of_sales']);
        $opex = $section(['operating_expense']);
        $otherIncome = $section(['other_income']);
        $otherExpense = $section(['other_expense']);
        $gross = round($income['total'] - $cos['total'], 2);
        $operating = round($gross - $opex['total'], 2);
        $net = round($operating + $otherIncome['total'] - $otherExpense['total'], 2);

        return [
            'income' => $income, 'cost_of_sales' => $cos, 'gross_profit' => $gross,
            'operating_expenses' => $opex, 'operating_profit' => $operating,
            'other_income' => $otherIncome, 'other_expenses' => $otherExpense, 'net_profit' => $net,
        ];
    }

    private function netProfit(?string $from, string $to, bool $excludeClosing = false): float
    {
        $m = $this->movements($from, $to, $excludeClosing);

        return round(-$this->accounts()->whereIn('type', ['income', 'expense'])->sum(fn ($a) => $m[$a->id] ?? 0), 2);
    }

    public function balanceSheet(string $asAt): array
    {
        $m = $this->movements(null, $asAt);
        $yearStart = AccountingSetting::current()->yearStart(Carbon::parse($asAt));
        $groups = [];
        foreach (self::GROUPS as $type => $sections) {
            foreach ($sections as $label => $subtypes) {
                $rows = $this->accounts()->whereIn('subtype', $subtypes)->map(fn ($a) => [
                    'account_id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'amount' => $this->natural($a, $m[$a->id] ?? 0),
                ])->filter(fn ($r) => abs($r['amount']) >= 0.005)->values();
                $groups[$type][] = ['label' => $label, 'rows' => $rows, 'total' => round($rows->sum('amount'), 2)];
            }
        }

        // Equity: posted equity accounts + profits not yet closed off (prior years → retained earnings; this year → current earnings).
        $equityRows = $this->accounts()->where('type', 'equity')->map(fn ($a) => [
            'account_id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'amount' => $this->natural($a, $m[$a->id] ?? 0),
        ])->values();
        $prior = $this->netProfit(null, $yearStart->subDay()->toDateString());
        $current = $this->netProfit($yearStart->toDateString(), $asAt);
        $equityRows = $equityRows->map(function ($r) use ($prior) {
            if ($this->accounts()->firstWhere('id', $r['account_id'])?->subtype === 'retained_earnings') {
                $r['amount'] = round($r['amount'] + $prior, 2);
            }

            return $r;
        })->filter(fn ($r) => abs($r['amount']) >= 0.005)->values();
        $equityRows->push(['account_id' => null, 'code' => '', 'name' => 'Current year earnings', 'amount' => $current]);

        $assets = round(collect($groups['asset'])->sum('total'), 2);
        $liabilities = round(collect($groups['liability'])->sum('total'), 2);
        $equity = round($equityRows->sum('amount'), 2);

        return [
            'as_at' => $asAt, 'financial_year_start' => $yearStart->toDateString(),
            'assets' => $groups['asset'], 'total_assets' => $assets,
            'liabilities' => $groups['liability'], 'total_liabilities' => $liabilities,
            'equity' => ['rows' => $equityRows, 'total' => $equity],
            'total_liabilities_and_equity' => round($liabilities + $equity, 2),
            'balanced' => abs($assets - $liabilities - $equity) < 0.01,
        ];
    }

    /** Indirect method: net profit adjusted for balance-sheet movements, classified by account subtype. */
    public function cashFlow(string $from, string $to): array
    {
        // Year-end closing journals are non-cash and net out: leave them out of every figure here.
        $opening = $this->movements(null, Carbon::parse($from)->subDay()->toDateString(), true);
        $closing = $this->movements(null, $to, true);
        $profit = $this->netProfit($from, $to, true);
        $sections = ['operating' => [], 'investing' => [], 'financing' => []];
        $cashOpen = 0;
        $cashClose = 0;

        foreach ($this->accounts()->whereIn('type', ['asset', 'liability', 'equity']) as $a) {
            $o = $opening[$a->id] ?? 0;
            $c = $closing[$a->id] ?? 0;
            if ($a->subtype === 'bank') {
                $cashOpen += $o;
                $cashClose += $c;

                continue;
            }
            $effect = round(-($c - $o), 2); // an increase in a debit balance uses cash
            if (abs($effect) < 0.005) {
                continue;
            }
            $bucket = match ($a->subtype) {
                'fixed_asset' => 'investing',
                'long_term_liability', 'equity', 'retained_earnings' => 'financing',
                default => 'operating',
            };
            $sections[$bucket][] = ['code' => $a->code, 'name' => $a->name, 'amount' => $effect];
        }
        $op = round($profit + collect($sections['operating'])->sum('amount'), 2);
        $inv = round(collect($sections['investing'])->sum('amount'), 2);
        $fin = round(collect($sections['financing'])->sum('amount'), 2);

        return [
            'from' => $from, 'to' => $to, 'net_profit' => $profit,
            'operating' => ['rows' => $sections['operating'], 'total' => $op],
            'investing' => ['rows' => $sections['investing'], 'total' => $inv],
            'financing' => ['rows' => $sections['financing'], 'total' => $fin],
            'net_change' => round($op + $inv + $fin, 2),
            'opening_cash' => round($cashOpen, 2), 'closing_cash' => round($cashClose, 2),
        ];
    }

    public function generalLedger(int $accountId, string $from, string $to): array
    {
        $account = Account::query()->findOrFail($accountId);
        $openingDm = $this->movements(null, Carbon::parse($from)->subDay()->toDateString())[$account->id] ?? 0;
        $running = $this->natural($account, $openingDm);
        $opening = $running;
        $lines = JournalLine::with(['entry', 'contact'])
            ->join('acc_journal_entries as je', 'je.id', '=', 'acc_journal_lines.journal_entry_id')
            ->where('je.status', 'posted')->where('acc_journal_lines.account_id', $account->id)
            ->whereBetween('je.date', [$from, $to])
            ->orderBy('je.date')->orderBy('je.id')->select('acc_journal_lines.*')->get()
            ->map(function ($l) use (&$running, $account) {
                $running = round($running + $this->natural($account, $l->debit - $l->credit), 2);

                return [
                    'date' => $l->entry->date->toDateString(), 'entry_id' => $l->journal_entry_id, 'number' => $l->entry->number,
                    'source' => $l->entry->sourceLabel(), 'reference' => $l->entry->reference,
                    'description' => $l->description ?: $l->entry->memo, 'contact' => $l->contact?->name,
                    'debit' => $l->debit, 'credit' => $l->credit, 'balance' => $running,
                ];
            });

        return [
            'account' => ['id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'type' => $account->type],
            'from' => $from, 'to' => $to, 'opening_balance' => $opening, 'lines' => $lines, 'closing_balance' => $running,
        ];
    }

    /** Debtors (invoices) or creditors (bills) outstanding at $asAt, bucketed by days past due. */
    public function aging(string $kind, string $asAt): array
    {
        $class = $kind === 'payables' ? Bill::class : Invoice::class;
        $at = Carbon::parse($asAt);
        $buckets = ['current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'd90plus' => 0];
        $byContact = [];
        foreach ($class::query()->with('contact')->whereIn('status', ['approved', 'partial'])->where('date', '<=', $asAt)->get() as $doc) {
            $due = $doc->balanceDue();
            if ($due < 0.005) {
                continue;
            }
            $late = $doc->due_date->lt($at) ? (int) $doc->due_date->diffInDays($at) : 0;
            $b = match (true) { $late <= 0 => 'current', $late <= 30 => 'd30', $late <= 60 => 'd60', $late <= 90 => 'd90', default => 'd90plus' };
            $id = $doc->contact_id;
            $byContact[$id] ??= ['contact_id' => $id, 'contact' => $doc->contact->name] + $buckets + ['total' => 0];
            $byContact[$id][$b] = round($byContact[$id][$b] + $due, 2);
            $byContact[$id]['total'] = round($byContact[$id]['total'] + $due, 2);
            $buckets[$b] = round($buckets[$b] + $due, 2);
        }
        $rows = collect($byContact)->sortByDesc('total')->values();

        return ['kind' => $kind, 'as_at' => $asAt, 'rows' => $rows, 'totals' => $buckets + ['total' => round(array_sum($buckets), 2)]];
    }

    /** VAT201 summary for a period. Verify against SARS eFiling before submitting. */
    public function vat(string $from, string $to): array
    {
        $rates = TaxRate::query()->get()->keyBy('id');
        $lines = JournalLine::query()
            ->join('acc_journal_entries as je', 'je.id', '=', 'acc_journal_lines.journal_entry_id')
            ->join('acc_accounts as a', 'a.id', '=', 'acc_journal_lines.account_id')
            ->where('je.status', 'posted')->whereBetween('je.date', [$from, $to])
            ->whereNotNull('acc_journal_lines.tax_rate_id')
            ->select('acc_journal_lines.*', 'a.type as account_type', 'a.subtype as account_subtype')->get();

        // Supplies (sales) by rate, from income lines; purchases by rate, from expense/asset lines.
        $supplies = ['standard' => 0, 'zero' => 0, 'exempt' => 0];
        $purchases = ['standard' => 0, 'zero' => 0, 'exempt' => 0];
        $outputVat = 0;
        $inputVat = 0;
        foreach ($lines as $l) {
            $code = $rates[$l->tax_rate_id]->code ?? 'NONE';
            $bucket = ['STD' => 'standard', 'ZERO' => 'zero', 'EXEMPT' => 'exempt'][$code] ?? null;
            if ($l->account_subtype === 'vat_output') {
                $outputVat += $l->credit - $l->debit;
            } elseif ($l->account_subtype === 'vat_input') {
                $inputVat += $l->debit - $l->credit;
            } elseif ($bucket && $l->account_type === 'income') {
                $supplies[$bucket] += $l->credit - $l->debit;
            } elseif ($bucket && in_array($l->account_type, ['expense', 'asset'], true)) {
                $purchases[$bucket] += $l->debit - $l->credit;
            }
        }
        $outputVat = round($outputVat, 2);
        $inputVat = round($inputVat, 2);
        $std = round($supplies['standard'], 2);

        return [
            'from' => $from, 'to' => $to,
            'supplies' => [
                'standard_excl' => $std, 'standard_incl' => round($std + $outputVat, 2),
                'zero_rated' => round($supplies['zero'], 2), 'exempt' => round($supplies['exempt'], 2),
            ],
            'output_vat' => $outputVat,
            'purchases' => ['standard_excl' => round($purchases['standard'], 2), 'zero_rated' => round($purchases['zero'], 2), 'exempt' => round($purchases['exempt'], 2)],
            'input_vat' => $inputVat,
            'net_vat' => round($outputVat - $inputVat, 2), // positive = payable to SARS, negative = refund due
        ];
    }


    /* ------------------------------------------------------------------ multi-column statements */

    public const PL_SECTIONS = [
        'income' => ['Income', ['revenue']],
        'cost_of_sales' => ['Cost of sales', ['cost_of_sales']],
        'operating_expenses' => ['Operating expenses', ['operating_expense']],
        'other_income' => ['Other income', ['other_income']],
        'other_expenses' => ['Other expenses', ['other_expense']],
    ];

    /**
     * P&L with one column per period (comparatives, months, cost centres).
     *
     * @param  array<int, array{label:string, from:string, to:string, cost_centre?:?int}>  $columns
     */
    public function plColumns(array $columns): array
    {
        $moves = array_map(fn ($c) => $this->movements($c['from'], $c['to'], true, $c['cost_centre'] ?? null), $columns);
        $n = count($columns);
        $sections = [];
        foreach (self::PL_SECTIONS as $key => [$title, $subtypes]) {
            $rows = [];
            foreach ($this->accounts()->whereIn('subtype', $subtypes) as $a) {
                $amounts = array_map(fn ($m) => $this->natural($a, $m[$a->id] ?? 0), $moves);
                if (collect($amounts)->contains(fn ($v) => abs($v) >= 0.005)) {
                    $rows[] = ['account_id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'amounts' => $amounts];
                }
            }
            $totals = [];
            for ($i = 0; $i < $n; $i++) {
                $totals[$i] = round(array_sum(array_map(fn ($r) => $r['amounts'][$i], $rows)), 2);
            }
            $sections[$key] = ['title' => $title, 'rows' => $rows, 'totals' => $totals];
        }
        $calc = fn (callable $f) => array_map($f, range(0, $n - 1));
        $gross = $calc(fn ($i) => round($sections['income']['totals'][$i] - $sections['cost_of_sales']['totals'][$i], 2));
        $operating = $calc(fn ($i) => round($gross[$i] - $sections['operating_expenses']['totals'][$i], 2));
        $net = $calc(fn ($i) => round($operating[$i] + $sections['other_income']['totals'][$i] - $sections['other_expenses']['totals'][$i], 2));

        return ['columns' => $columns, 'sections' => $sections, 'gross_profit' => $gross, 'operating_profit' => $operating, 'net_profit' => $net,
            'gross_margin' => $calc(fn ($i) => $sections['income']['totals'][$i] > 0 ? round($gross[$i] / $sections['income']['totals'][$i] * 100, 1) : null)];
    }

    /** Balance sheet at several dates side by side (e.g. this year end vs last year end). */
    public function balanceSheetColumns(array $dates): array
    {
        $sheets = array_map(fn ($d) => $this->balanceSheet($d), $dates);
        $merge = function (array $groupsPerSheet) {
            // [$sheetIdx => ['label','rows','total']] → rows keyed by account
            $rows = [];
            foreach ($groupsPerSheet as $i => $g) {
                foreach ($g['rows'] as $r) {
                    $k = $r['account_id'] ?? $r['name'];
                    $rows[$k] ??= ['code' => $r['code'], 'name' => $r['name'], 'account_id' => $r['account_id'] ?? null, 'amounts' => array_fill(0, count($groupsPerSheet), 0)];
                    $rows[$k]['amounts'][$i] = $r['amount'];
                }
            }

            return array_values($rows);
        };
        $out = ['dates' => $dates, 'sections' => []];
        foreach (['assets' => 'asset', 'liabilities' => 'liability'] as $key => $_) {
            foreach (array_keys($sheets[0][$key]) as $gi) {
                $per = array_map(fn ($s) => $s[$key][$gi], $sheets);
                $out['sections'][] = ['label' => $per[0]['label'], 'rows' => $merge($per), 'totals' => array_column($per, 'total'), 'kind' => $key];
            }
            if ($key === 'assets') {
                $out['sections'][] = ['label' => 'Total assets', 'rows' => [], 'totals' => array_column($sheets, 'total_assets'), 'kind' => 'grand'];
            }
        }
        $out['sections'][] = ['label' => 'Equity', 'rows' => $merge(array_map(fn ($s) => $s['equity'], $sheets)), 'totals' => array_map(fn ($s) => $s['equity']['total'], $sheets), 'kind' => 'equity'];
        $out['sections'][] = ['label' => 'Total liabilities & equity', 'rows' => [], 'totals' => array_column($sheets, 'total_liabilities_and_equity'), 'kind' => 'grand'];
        $out['balanced'] = collect($sheets)->every(fn ($s) => $s['balanced']);

        return $out;
    }

    /* ------------------------------------------------------------------ listings */

    /** Journal report (day book): every posted entry in the period with its lines. */
    public function dayBook(string $from, string $to, ?string $source = null, bool $includeVoid = false): array
    {
        $entries = JournalEntry::query()->with(['lines.account', 'lines.contact', 'creator'])
            ->whereBetween('date', [$from, $to])
            ->when(! $includeVoid, fn ($q) => $q->where('status', 'posted'))
            ->when($source === 'manual', fn ($q) => $q->whereNull('source_type'))
            ->when($source && $source !== 'manual', fn ($q) => $q->where('source_type', $source))
            ->orderBy('date')->orderBy('id')->limit(1500)->get();

        return ['from' => $from, 'to' => $to, 'entries' => $entries->map(fn ($e) => [
            'id' => $e->id, 'number' => $e->number, 'date' => $e->date->toDateString(), 'source' => $e->sourceLabel(), 'reference' => $e->reference,
            'memo' => $e->memo, 'status' => $e->status, 'by' => $e->creator?->name,
            'lines' => $e->lines->map(fn ($l) => ['account' => $l->account?->code.' '.$l->account?->name, 'contact' => $l->contact?->name,
                'description' => $l->description, 'debit' => $l->debit, 'credit' => $l->credit])->all(),
            'total' => round($e->lines->sum('debit'), 2),
        ])->all(), 'total' => round($entries->where('status', 'posted')->sum(fn ($e) => $e->lines->sum('debit')), 2), 'truncated' => $entries->count() >= 1500];
    }

    /** Account transactions: every posted line in the period, filterable. */
    public function accountTransactions(string $from, string $to, array $f = []): array
    {
        $lines = JournalLine::query()->with(['account', 'contact', 'costCentre', 'entry'])
            ->join('acc_journal_entries as je', 'je.id', '=', 'acc_journal_lines.journal_entry_id')
            ->where('je.status', 'posted')->whereBetween('je.date', [$from, $to])
            ->when(! empty($f['account_id']), fn ($q) => $q->where('acc_journal_lines.account_id', $f['account_id']))
            ->when(! empty($f['type']), fn ($q) => $q->whereIn('acc_journal_lines.account_id', Account::query()->where('type', $f['type'])->pluck('id')))
            ->when(! empty($f['contact_id']), fn ($q) => $q->where('acc_journal_lines.contact_id', $f['contact_id']))
            ->when(isset($f['cost_centre']) && $f['cost_centre'] !== null && $f['cost_centre'] !== '', fn ($q) => (int) $f['cost_centre'] === 0
                ? $q->whereNull('acc_journal_lines.cost_centre_id') : $q->where('acc_journal_lines.cost_centre_id', (int) $f['cost_centre']))
            ->orderBy('je.date')->orderBy('je.id')->select('acc_journal_lines.*')->limit(3000)->get();

        return ['from' => $from, 'to' => $to, 'lines' => $lines->map(fn ($l) => [
            'date' => $l->entry->date->toDateString(), 'number' => $l->entry->number, 'entry_id' => $l->journal_entry_id, 'source' => $l->entry->sourceLabel(),
            'account' => $l->account->code.' '.$l->account->name, 'contact' => $l->contact?->name, 'cost_centre' => $l->costCentre?->name,
            'description' => $l->description ?: $l->entry->memo, 'reference' => $l->entry->reference, 'debit' => $l->debit, 'credit' => $l->credit,
        ])->all(), 'total_debit' => round($lines->sum('debit'), 2), 'total_credit' => round($lines->sum('credit'), 2), 'truncated' => $lines->count() >= 3000];
    }

    /** Sales by customer (invoices less credit notes) or purchases by supplier (bills less supplier credits). */
    public function byContact(string $kind, string $from, string $to): array
    {
        $isSales = $kind === 'sales';
        $docClass = $isSales ? Invoice::class : Bill::class;
        $rows = [];
        foreach ($docClass::query()->with('contact')->whereNotIn('status', ['draft', 'void'])->whereBetween('date', [$from, $to])->get() as $d) {
            $r = &$rows[$d->contact_id];
            $r ??= ['contact_id' => $d->contact_id, 'contact' => $d->contact->name, 'count' => 0, 'gross' => 0, 'credits' => 0, 'vat' => 0, 'outstanding' => 0];
            $r['count']++;
            $r['gross'] += $d->subtotal;
            $r['vat'] += $d->vat_total;
            $r['outstanding'] += max($d->balanceDue(), 0);
            unset($r);
        }
        foreach (CreditNote::query()->with('contact')->where('kind', $isSales ? 'customer' : 'supplier')->where('is_write_off', false)
            ->whereIn('status', ['open', 'applied'])->whereBetween('date', [$from, $to])->get() as $c) {
            $r = &$rows[$c->contact_id];
            $r ??= ['contact_id' => $c->contact_id, 'contact' => $c->contact->name, 'count' => 0, 'gross' => 0, 'credits' => 0, 'vat' => 0, 'outstanding' => 0];
            $r['credits'] += $c->subtotal;
            $r['vat'] -= $c->vat_total;
            unset($r);
        }
        $rows = collect($rows)->map(fn ($r) => $r + ['net' => round($r['gross'] - $r['credits'], 2)])->sortByDesc('net')->values();
        $total = round($rows->sum('net'), 2);

        return ['kind' => $kind, 'from' => $from, 'to' => $to, 'rows' => $rows->map(fn ($r) => $r + ['share' => $total > 0 ? round($r['net'] / $total * 100, 1) : null])->all(),
            'totals' => ['count' => $rows->sum('count'), 'gross' => round($rows->sum('gross'), 2), 'credits' => round($rows->sum('credits'), 2), 'net' => $total,
                'vat' => round($rows->sum('vat'), 2), 'outstanding' => round($rows->sum('outstanding'), 2)]];
    }

    /** Key figures for a month vs the month before and the year to date, plus ratios. */
    public function executiveSummary(string $asAt): array
    {
        $at = Carbon::parse($asAt);
        $mFrom = $at->copy()->startOfMonth()->toDateString();
        $pFrom = $at->copy()->startOfMonth()->subMonthNoOverflow()->toDateString();
        $pTo = $at->copy()->startOfMonth()->subDay()->toDateString();
        $yFrom = AccountingSetting::current()->yearStart($at)->toDateString();
        $pl = $this->plColumns([
            ['label' => $at->format('M Y').' (to date)', 'from' => $mFrom, 'to' => $asAt],
            ['label' => Carbon::parse($pFrom)->format('M Y'), 'from' => $pFrom, 'to' => $pTo],
            ['label' => 'Year to date', 'from' => $yFrom, 'to' => $asAt],
        ]);
        $bs = $this->balanceSheet($asAt);
        $sumSub = fn (array $subs) => round($this->accounts()->whereIn('subtype', $subs)->sum(fn ($a) => $this->balance($a, $asAt)), 2);
        $cash = round($this->accounts()->where('subtype', 'bank')->sum(fn ($a) => $this->balance($a, $asAt)), 2);
        $ar = $this->balance(Account::system('ar'), $asAt);
        $ap = $this->balance(Account::system('ap'), $asAt);
        $currentAssets = $sumSub(['bank', 'receivable', 'current_asset', 'vat_input']);
        $currentLiabilities = $sumSub(['payable', 'current_liability', 'vat_output']);
        $last90 = $this->plColumns([['label' => '90', 'from' => $at->copy()->subDays(89)->toDateString(), 'to' => $asAt]]);
        $sales90 = $last90['sections']['income']['totals'][0];
        $spend90 = $last90['sections']['cost_of_sales']['totals'][0] + $last90['sections']['operating_expenses']['totals'][0];
        $col = fn ($i) => [
            'income' => $pl['sections']['income']['totals'][$i], 'cost_of_sales' => $pl['sections']['cost_of_sales']['totals'][$i],
            'gross_profit' => $pl['gross_profit'][$i], 'expenses' => $pl['sections']['operating_expenses']['totals'][$i], 'net_profit' => $pl['net_profit'][$i],
            'gross_margin' => $pl['gross_margin'][$i],
            'net_margin' => $pl['sections']['income']['totals'][$i] > 0 ? round($pl['net_profit'][$i] / $pl['sections']['income']['totals'][$i] * 100, 1) : null,
        ];

        return [
            'as_at' => $asAt, 'labels' => array_column($pl['columns'], 'label'), 'columns' => [$col(0), $col(1), $col(2)],
            'position' => [
                'cash' => $cash, 'receivables' => $ar, 'payables' => $ap, 'current_assets' => $currentAssets, 'current_liabilities' => $currentLiabilities,
                'net_assets' => round($bs['total_assets'] - $bs['total_liabilities'], 2),
                'current_ratio' => $currentLiabilities > 0 ? round($currentAssets / $currentLiabilities, 2) : null,
                'debtor_days' => $sales90 > 0 ? (int) round($ar / ($sales90 / 90)) : null,
                'creditor_days' => $spend90 > 0 ? (int) round($ap / ($spend90 / 90)) : null,
            ],
        ];
    }

    /** Cost centres with activity (or all active ones), for P&L-by-cost-centre columns. */
    public function costCentreColumns(string $from, string $to): array
    {
        $cols = CostCentre::query()->orderBy('code')->get()->map(fn ($c) => ['label' => $c->name, 'from' => $from, 'to' => $to, 'cost_centre' => $c->id])->all();
        $cols[] = ['label' => 'Unassigned', 'from' => $from, 'to' => $to, 'cost_centre' => 0];
        $cols[] = ['label' => 'Total', 'from' => $from, 'to' => $to, 'cost_centre' => null];

        return $this->plColumns($cols);
    }

    /** Natural balance of one account at a date (used for bank balances & dashboard). */
    public function balance(Account $a, ?string $asAt = null): float
    {
        return $this->natural($a, $this->movements(null, $asAt ?? now()->toDateString())[$a->id] ?? 0);
    }
}
