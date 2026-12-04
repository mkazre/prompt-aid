<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Bill;
use App\Models\Accounting\Budget;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\RecurringDocument;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Recurring invoices/bills and budgets (budget vs actual). */
class Planning
{
    public function __construct(private DocumentService $documents, private Reports $reports) {}

    /** Raise every recurring document that is due (run daily by Tick; safe to re-run). */
    public function runRecurring(?Carbon $today = null): int
    {
        $today ??= now()->startOfDay();
        $made = 0;
        foreach (RecurringDocument::query()->where('is_active', true)->whereDate('next_run_on', '<=', $today->toDateString())->get() as $r) {
            try {
                DB::transaction(function () use ($r, &$made) {
                    $date = Carbon::parse($r->next_run_on);
                    $class = $r->kind === 'bill' ? Bill::class : Invoice::class;
                    $doc = $this->documents->save(new $class, ['contact_id' => $r->contact_id, 'date' => $date->toDateString(),
                        'due_date' => $date->copy()->addDays((int) $r->due_days)->toDateString(), 'reference' => $r->reference ? $r->reference.' '.$date->format('M Y') : null,
                        'lines' => $r->lines, 'notes' => 'Recurring '.$r->frequency.' '.$r->kind], null);
                    if ($r->auto_approve) {
                        $this->documents->approve($doc, null);
                    }
                    $next = match ($r->frequency) { 'quarterly' => $date->copy()->addMonthsNoOverflow(3), 'yearly' => $date->copy()->addYearNoOverflow(), default => $date->copy()->addMonthNoOverflow() };
                    $next = $next->day(min((int) $r->day_of_month, $next->daysInMonth));
                    $r->update(['next_run_on' => $next->toDateString(), 'is_active' => ! $r->ends_on || $next->lte($r->ends_on)]);
                    $made++;
                });
            } catch (\Throwable $e) {
                // One bad template (archived account, locked period…) must not stop the others.
                Log::warning('[Accounting] recurring document '.$r->id.' failed: '.$e->getMessage());
            }
        }

        return $made;
    }

    /** @return array{0: array<int,string>, 1: string, 2: string} months (YYYY-MM), from, to of the financial year starting in $year (0 = current). */
    public function fyMonths(int $year = 0): array
    {
        $settings = AccountingSetting::current();
        $start = $year ? Carbon::create($year, (int) $settings->financial_year_start_month, 1) : Carbon::instance($settings->yearStart(now()));
        $months = collect(range(0, 11))->map(fn ($i) => $start->copy()->addMonths($i)->format('Y-m'))->all();

        return [$months, $start->toDateString(), $start->copy()->addYear()->subDay()->toDateString()];
    }

    /** account_id => [period => amount] for the financial year. */
    public function budgets(int $year = 0): array
    {
        [$months] = $this->fyMonths($year);

        return Budget::query()->whereIn('period', $months)->get()->groupBy('account_id')
            ->map(fn ($rows) => $rows->pluck('amount', 'period')->all())->all();
    }

    /** @param array<string, float|string|null> $amounts period => amount (empty removes) */
    public function saveBudget(int $accountId, array $amounts): void
    {
        DB::transaction(function () use ($accountId, $amounts) {
            foreach ($amounts as $period => $amount) {
                if (! preg_match('/^\d{4}-\d{2}$/', (string) $period)) {
                    continue;
                }
                $amount === null || $amount === ''
                    ? Budget::query()->where('account_id', $accountId)->where('period', $period)->delete()
                    : Budget::query()->updateOrCreate(['account_id' => $accountId, 'period' => $period], ['amount' => round((float) $amount, 2)]);
            }
        });
    }

    /** Budget vs actual for income & expense accounts, financial year to date. */
    public function budgetVsActual(int $year = 0): array
    {
        [$months, $from, $to] = $this->fyMonths($year);
        $to = min($to, now()->toDateString());
        $budgets = Budget::query()->whereIn('period', $months)->get()->groupBy('account_id');
        $actual = $this->reports->movements($from, $to, true);
        $rows = Account::query()->whereIn('type', ['income', 'expense'])->orderBy('code')->get()->map(function ($a) use ($budgets, $actual, $months, $to) {
            $elapsed = collect($months)->filter(fn ($m) => $m <= substr($to, 0, 7));
            $budget = round((float) ($budgets[$a->id] ?? collect())->whereIn('period', $elapsed->all())->sum('amount'), 2);
            $act = round(($a->isDebitNormal() ? 1 : -1) * ($actual[$a->id] ?? 0), 2);

            return ['account_id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type, 'budget' => $budget, 'actual' => $act,
                'variance' => round($act - $budget, 2), 'percent' => $budget ? round($act / $budget * 100) : null,
                'full_year_budget' => round((float) ($budgets[$a->id] ?? collect())->sum('amount'), 2)];
        })->filter(fn ($r) => $r['budget'] || $r['actual'] || $r['full_year_budget'])->values()->all();

        return ['from' => $from, 'to' => $to, 'rows' => $rows];
    }
}
