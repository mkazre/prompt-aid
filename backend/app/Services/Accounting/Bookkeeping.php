<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\YearEnd;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Bank transfers, opening balances (take-on from another system) and the year-end close. */
class Bookkeeping
{
    public function __construct(private Ledger $ledger, private Reports $reports) {}

    /** Move money between two bank / cash / card accounts (optionally with a bank fee on the "from" side). */
    public function transfer(array $data, ?User $by): JournalEntry
    {
        $from = Account::query()->findOrFail($data['from_account_id']);
        $to = Account::query()->findOrFail($data['to_account_id']);
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to_account_id' => 'Choose two different accounts.']);
        }
        $amount = round((float) $data['amount'], 2);
        $fee = round((float) ($data['fee'] ?? 0), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above R0.00.']);
        }
        $ref = ($data['reference'] ?? null) ?: 'Transfer';
        $lines = [
            ['account_id' => $to->id, 'debit' => $amount, 'description' => 'Transfer from '.$from->name],
            ['account_id' => $from->id, 'credit' => round($amount + $fee, 2), 'description' => 'Transfer to '.$to->name],
        ];
        if ($fee > 0) {
            $lines[] = ['account_id' => Account::systemId('bank_charges'), 'debit' => $fee, 'description' => 'Transfer fee'];
        }

        return $this->ledger->post([
            'date' => $data['date'], 'reference' => $ref, 'memo' => 'Transfer: '.$from->name.' → '.$to->name,
            'source_type' => JournalEntry::SOURCE_TRANSFER,
        ], $lines, null, $by);
    }

    /* ---------------------------------------------------------------- opening balances */

    public function openingEntry(): ?JournalEntry
    {
        return JournalEntry::query()->with('lines')->where('source_type', JournalEntry::SOURCE_OPENING)->where('status', 'posted')->latest('id')->first();
    }

    /**
     * Post (or re-post) the balances brought forward from the previous system as at $date. Any difference goes to
     * Opening Balance Equity. Debtors / creditors are captured as outstanding invoices and bills instead (so each
     * one can be paid), which is why the control accounts are excluded here.
     *
     * @param  array<int, array{account_id:int, debit?:float, credit?:float}>  $rows
     */
    public function saveOpeningBalances(string $date, array $rows, ?User $by): ?JournalEntry
    {
        $blocked = Account::query()->whereIn('system_key', ['ar', 'ap', 'opening_balance'])->pluck('name', 'id');
        $lines = [];
        $net = 0;
        foreach ($rows as $i => $r) {
            if (empty($r['account_id'])) {
                continue;
            }
            if ($blocked->has($r['account_id'])) {
                throw ValidationException::withMessages(["rows.$i.account_id" => $blocked[$r['account_id']].': capture outstanding invoices / bills instead (or leave it out).']);
            }
            $d = Ledger::cents($r['debit'] ?? 0) - Ledger::cents($r['credit'] ?? 0);
            if ($d === 0) {
                continue;
            }
            $net += $d;
            $lines[] = ['account_id' => (int) $r['account_id'], $d > 0 ? 'debit' : 'credit' => abs($d) / 100, 'description' => 'Opening balance'];
        }
        if ($net !== 0) {
            $lines[] = ['account_id' => Account::systemId('opening_balance'), $net > 0 ? 'credit' : 'debit' => abs($net) / 100, 'description' => 'Opening balance difference'];
        }

        return DB::transaction(function () use ($date, $lines, $by) {
            $old = $this->openingEntry();
            if ($old) {
                $this->ledger->void($old);
            }
            if (count($lines) < 2) {
                return null;
            }
            $n = JournalEntry::query()->where('source_type', JournalEntry::SOURCE_OPENING)->count() + 1;

            return $this->ledger->post([
                'date' => $date, 'reference' => 'Opening balances', 'memo' => 'Balances brought forward as at '.Carbon::parse($date)->format('j M Y'),
                'source_type' => JournalEntry::SOURCE_OPENING, 'source_id' => 1, 'source_event' => 'v'.$n,
            ], $lines, null, $by);
        });
    }

    /* ---------------------------------------------------------------- year end */

    public function yearBounds(int $year): array
    {
        $start = CarbonImmutable::create($year, (int) AccountingSetting::current()->financial_year_start_month, 1)->startOfDay();

        return [$start, $start->addYear()->subDay()];
    }

    /** Financial years from the first posting to the current one, newest first, with their close status. */
    public function years(): array
    {
        $first = JournalEntry::query()->where('status', 'posted')->min('date');
        $s = AccountingSetting::current();
        $current = (int) $s->yearStart(now())->format('Y');
        $oldest = $first ? (int) $s->yearStart(Carbon::parse($first))->format('Y') : $current;
        $out = [];
        for ($y = $current; $y >= $oldest; $y--) {
            [$start, $end] = $this->yearBounds($y);
            $ye = YearEnd::query()->where('year', $y)->latest('id')->first();
            $out[] = [
                'year' => $y, 'label' => 'FY '.$start->format('M Y').' – '.$end->format('M Y'), 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(),
                'status' => $ye?->status === 'closed' ? 'closed' : ($end->lt(now()->startOfDay()) ? 'open_past' : 'current'),
                'net_profit' => $ye?->status === 'closed' ? $ye->net_profit : $this->reports->profitAndLoss($start->toDateString(), $end->toDateString())['net_profit'],
                'closed_at' => $ye?->status === 'closed' ? $ye->closed_at : null, 'closed_by' => $ye?->status === 'closed' ? $ye->closer?->name : null,
            ];
        }

        return $out;
    }

    /** Close income & expense accounts into Retained Earnings at year end and lock the year. */
    public function closeYear(int $year, ?User $by): YearEnd
    {
        [$start, $end] = $this->yearBounds($year);
        if ($end->gte(now()->startOfDay())) {
            throw ValidationException::withMessages(['year' => 'A financial year can only be closed after it has ended ('.$end->format('j M Y').').']);
        }
        if (YearEnd::query()->where('year', $year)->where('status', 'closed')->exists()) {
            throw ValidationException::withMessages(['year' => 'This year is already closed.']);
        }
        $m = $this->reports->movements($start->toDateString(), $end->toDateString(), excludeClosing: true);
        $lines = [];
        $net = 0; // cents: income − expenses for the year (= net profit)
        foreach (Account::query()->whereIn('type', ['income', 'expense'])->get() as $a) {
            $dm = (float) ($m[$a->id] ?? 0); // debit − credit
            if (abs($dm) < 0.005) {
                continue;
            }
            $lines[] = ['account_id' => $a->id, $dm > 0 ? 'credit' : 'debit' => round(abs($dm), 2), 'description' => 'Year-end close'];
            $net -= Ledger::cents($dm);
        }
        $profit = $net / 100;
        if ($lines) {
            $lines[] = ['account_id' => Account::systemId('retained_earnings'), $net > 0 ? 'credit' : 'debit' => abs($net) / 100, 'description' => 'Net '.($profit >= 0 ? 'profit' : 'loss').' for the year'];
        }

        return DB::transaction(function () use ($year, $start, $end, $lines, $profit, $by) {
            $entry = null;
            if (count($lines) >= 2) {
                $n = JournalEntry::query()->where('source_type', JournalEntry::SOURCE_YEAR_END)->where('source_id', $year)->count() + 1;
                $entry = $this->ledger->post([
                    'date' => $end->toDateString(), 'reference' => 'Year end '.$end->format('Y'),
                    'memo' => 'Close income & expenses to retained earnings — '.$start->format('M Y').' to '.$end->format('M Y'),
                    'source_type' => JournalEntry::SOURCE_YEAR_END, 'source_id' => $year, 'source_event' => 'close-'.$n,
                ], $lines, null, $by);
            }
            $s = AccountingSetting::current();
            if (! $s->lock_date || $s->lock_date->lt($end)) {
                $s->update(['lock_date' => $end->toDateString()]);
            }

            return YearEnd::query()->create([
                'year' => $year, 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(), 'status' => 'closed',
                'net_profit' => $profit, 'journal_entry_id' => $entry?->id, 'closed_by' => $by?->id, 'closed_at' => now(),
            ]);
        });
    }

    /** Reopen the most recently closed year: unlock it and void the closing journal. */
    public function reopenYear(int $year): void
    {
        $ye = YearEnd::query()->where('year', $year)->where('status', 'closed')->latest('id')->first();
        if (! $ye) {
            throw ValidationException::withMessages(['year' => 'This year is not closed.']);
        }
        if (YearEnd::query()->where('year', '>', $year)->where('status', 'closed')->exists()) {
            throw ValidationException::withMessages(['year' => 'Reopen the later years first.']);
        }
        DB::transaction(function () use ($ye) {
            $s = AccountingSetting::current();
            $before = $ye->starts_on->copy()->subDay()->toDateString();
            if ($s->lock_date && $s->lock_date->gte($ye->starts_on)) {
                $s->update(['lock_date' => $before]);
            }
            if ($ye->journal) {
                $this->ledger->void($ye->journal);
            }
            $ye->update(['status' => 'reopened']);
        });
    }
}
