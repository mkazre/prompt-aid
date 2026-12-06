<?php

namespace App\Services\Sales;

use App\Filament\Resources\Sales\Commissions\CommissionResource;
use App\Models\Accounting\Account;
use App\Models\Accounting\Bill;
use App\Models\Accounting\Employee;
use App\Models\Accounting\Estimate;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\TaxRate;
use App\Models\Crm\Proposal;
use App\Models\Sales\Agent;
use App\Models\Sales\Commission;
use App\Models\Sales\CommissionPayout;
use App\Models\Sales\CommissionPlan;
use App\Models\Sales\Opportunity;
use App\Models\User;
use App\Services\Accounting\DocumentService;
use App\Services\Crm\Crm;
use App\Services\Payroll\InputQueue;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Commission: earned as the customer pays a won deal's invoice (part-paid earns part), at the payee's plan rate for the
 * deal type, with the above-target rate once the rep's month passes the plan's threshold. Paid out monthly: staff
 * through payroll (pay item COMM), agents through a supplier bill. The ledger only ever grows: a refund or a reversed
 * payment adds a negative row, so paid-out rows are never rewritten.
 *
 * Each invoice has two "slots": the rep (the deal's owner) and the agent (the deal's referring agent).
 */
class CommissionService
{
    public const PAYROLL_SOURCE = 'sales_commission';

    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Sales::ready() && Schema::hasTable('sales_commissions');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }

    /** The rep's plan (active, for staff) and the date it counts from, or null. */
    public static function planFor(?User $u): ?array
    {
        if (! $u) {
            return null;
        }
        $row = DB::table('sales_commission_members')->where('user_id', $u->id)->first();
        $plan = $row ? CommissionPlan::query()->whereKey($row->plan_id)->where('is_active', true)->whereIn('applies_to', ['staff', 'both'])->first() : null;

        return $plan ? ['plan' => $plan, 'starts_on' => Carbon::parse($row->starts_on)->startOfDay()] : null;
    }

    public static function agentPlan(?Agent $a): ?array
    {
        $plan = $a?->plan_id ? CommissionPlan::query()->whereKey($a->plan_id)->where('is_active', true)->whereIn('applies_to', ['agents', 'both'])->first() : null;

        return $plan ? ['plan' => $plan, 'starts_on' => $a->starts_on->copy()->startOfDay()] : null;
    }

    /** Create / change a plan. Reps added here leave any other plan (one plan per rep); reps already on it keep their start date. */
    public function savePlan(CommissionPlan $plan, array $d, ?User $by): CommissionPlan
    {
        if (! Sales::can('setup', $by)) {
            throw ValidationException::withMessages(['name' => 'Only a sales admin can change commission plans.']);
        }
        $name = trim((string) ($d['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Give the plan a name.']);
        }
        if (CommissionPlan::query()->whereKeyNot($plan->id ?? 0)->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => 'There is already a plan called '.$name.'.']);
        }
        $rate = function (string $k, bool $nullable = false) use ($d) {
            $v = $d[$k] ?? null;
            if ($nullable && ($v === null || $v === '')) {
                return null;
            }
            $v = (float) $v;
            if ($v < 0 || $v > 100) {
                throw ValidationException::withMessages([$k => 'A rate is a percentage between 0 and 100.']);
            }

            return round($v, 2);
        };
        $applies = array_key_exists($d['applies_to'] ?? '', CommissionPlan::APPLIES) ? $d['applies_to'] : 'staff';
        $from = (int) ($d['accelerator_from'] ?? 100);
        if ($from < 1 || $from > 1000) {
            throw ValidationException::withMessages(['accelerator_from' => 'Enter the % of target where the higher rate starts (e.g. 100).']);
        }
        $members = $applies === 'agents' ? collect() : collect((array) ($d['members'] ?? []))->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $bad = $members->first(fn ($id) => ! ($u = User::query()->find($id)) || ! Sales::can('view', $u));
        if ($bad) {
            throw ValidationException::withMessages(['members' => 'Only people on the sales team can be on a staff plan.']);
        }
        $startsOn = ! empty($d['members_start']) ? Carbon::parse($d['members_start'])->toDateString() : now()->toDateString();

        return DB::transaction(function () use ($plan, $d, $name, $rate, $applies, $from, $members, $startsOn) {
            $plan->fill([
                'name' => mb_substr($name, 0, 80), 'description' => $d['description'] ?? null, 'applies_to' => $applies,
                'rate_new' => $rate('rate_new'), 'rate_upsell' => $rate('rate_upsell'), 'rate_renewal' => $rate('rate_renewal'),
                'accelerator_rate' => $rate('accelerator_rate', true), 'accelerator_from' => $from, 'is_active' => (bool) ($d['is_active'] ?? true),
            ])->save();
            $current = DB::table('sales_commission_members')->where('plan_id', $plan->id)->pluck('user_id')->all();
            DB::table('sales_commission_members')->where('plan_id', $plan->id)->whereNotIn('user_id', $members->all() ?: [0])->delete();
            foreach ($members->diff($current) as $uid) {
                DB::table('sales_commission_members')->where('user_id', $uid)->delete();
                DB::table('sales_commission_members')->insert(['plan_id' => $plan->id, 'user_id' => $uid, 'starts_on' => $startsOn, 'created_at' => now(), 'updated_at' => now()]);
            }

            return $plan->fresh();
        });
    }

    /** Invoices raised for a deal: from its proposals directly, or through the quote a proposal became. */
    public static function invoicesFor(Opportunity $o): Collection
    {
        $proposals = Proposal::query()->where('opportunity_id', $o->id)->get(['id', 'invoice_id', 'estimate_id']);
        if ($proposals->isEmpty()) {
            return collect();
        }
        $pids = $proposals->pluck('id')->all();
        $estimateIds = Estimate::query()->where('origin_type', Proposal::class)->whereIn('origin_id', $pids)->pluck('id')
            ->merge($proposals->pluck('estimate_id')->filter())->unique()->values()->all();

        return Invoice::query()->where(function ($q) use ($pids, $estimateIds, $proposals) {
            $q->where(fn ($w) => $w->where('origin_type', Proposal::class)->whereIn('origin_id', $pids))
                ->orWhereIn('id', $proposals->pluck('invoice_id')->filter()->all());
            if ($estimateIds) {
                $q->orWhere(fn ($w) => $w->where('origin_type', Estimate::class)->whereIn('origin_id', $estimateIds));
            }
        })->get();
    }

    /** What the customer has really paid on an invoice, excl. VAT (credit notes are not money in). */
    public static function paidBase(Invoice $inv): float
    {
        if (in_array($inv->status, ['draft', 'void'], true) || (float) $inv->total <= 0) {
            return 0.0;
        }

        return round(min((float) $inv->subtotal, (float) $inv->amount_paid * (float) $inv->subtotal / (float) $inv->total), 2);
    }

    /** The date of the latest payment on the invoice (when the commission was earned). */
    private static function paidOn(Invoice $inv): Carbon
    {
        $d = DB::table('acc_payment_allocations as a')->join('acc_payments as p', 'p.id', '=', 'a.payment_id')
            ->where('a.document_type', $inv->getMorphClass())->where('a.document_id', $inv->id)->where('p.status', 'posted')->max('p.date');
        $d = $d ? Carbon::parse($d) : now();

        return $d->isFuture() ? now()->startOfDay() : $d->startOfDay();
    }

    /**
     * Brings the ledger up to date with every payment. Safe to run any time (page loads, the daily job, before a payout).
     *
     * @return array{earned: int, reversed: int}
     */
    public function sync(): array
    {
        if (! self::ready()) {
            return ['earned' => 0, 'reversed' => 0];
        }
        $lock = Cache::lock('sales.commission.sync', 120);
        if (! $lock->get()) {
            return ['earned' => 0, 'reversed' => 0];
        }
        try {
            $members = DB::table('sales_commission_members')->pluck('user_id')->all();
            $withRows = Commission::query()->whereNotNull('opportunity_id')->distinct()->pluck('opportunity_id')->all();
            $deals = Opportunity::query()->with(['owner', 'agent'])
                ->where(fn ($q) => $q->where(fn ($w) => $w->where('status', 'won')->where(fn ($p) => $p->whereIn('owner_id', $members ?: [0])->orWhereNotNull('agent_id')))
                    ->orWhereIn('id', $withRows ?: [0]))
                ->get();
            $out = ['earned' => 0, 'reversed' => 0];
            foreach ($deals as $o) {
                $invoices = self::invoicesFor($o);
                $known = Commission::query()->where('opportunity_id', $o->id)->whereNotNull('invoice_id')->distinct()->pluck('invoice_id');
                $invoices = $invoices->merge(Invoice::query()->whereIn('id', $known->diff($invoices->pluck('id'))->all())->get());
                foreach ($invoices as $inv) {
                    $base = $o->status === 'won' ? self::paidBase($inv) : 0.0;
                    foreach (['rep', 'agent'] as $slot) {
                        $r = DB::transaction(fn () => $this->syncSlot($o, $inv, $slot, $base));
                        $out[$r] = ($out[$r] ?? 0) + ($r === 'none' ? 0 : 1);
                    }
                }
            }
            unset($out['none']);

            return $out;
        } finally {
            $lock->release();
        }
    }

    /** Earn on the newly paid part of one invoice for one slot, or reverse what is no longer paid. */
    private function syncSlot(Opportunity $o, Invoice $inv, string $slot, float $base): string
    {
        $rows = Commission::query()->where('invoice_id', $inv->id)->where('opportunity_id', $o->id)->where('status', '!=', 'void')
            ->when($slot === 'agent', fn ($q) => $q->whereNotNull('agent_id'), fn ($q) => $q->whereNull('agent_id'))->lockForUpdate()->get();
        $had = round((float) $rows->sum('base'), 2);
        $delta = round($base - $had, 2);
        if (abs($delta) < 0.01) {
            return 'none';
        }

        if ($delta < 0) {
            // Take it back from whoever earned it, latest first.
            $left = -$delta;
            foreach ($rows->groupBy(fn ($c) => $c->agent_id ? 'a'.$c->agent_id : 'u'.$c->user_id)->sortByDesc(fn ($g) => $g->max('id')) as $g) {
                $net = round((float) $g->sum('base'), 2);
                $amt = round((float) $g->sum('amount'), 2);
                if ($net <= 0 || $left <= 0) {
                    continue;
                }
                $take = min($left, $net);
                $first = $g->first();
                Commission::query()->create([
                    'user_id' => $first->user_id, 'agent_id' => $first->agent_id, 'plan_id' => $first->plan_id, 'opportunity_id' => $o->id, 'invoice_id' => $inv->id,
                    'deal_type' => $first->deal_type, 'base' => -$take, 'rate' => $net > 0 ? round($amt / $net * 100, 3) : 0,
                    'amount' => -round($amt * $take / $net, 2), 'earned_on' => now()->toDateString(), 'status' => 'pending',
                    'note' => 'Payment on '.$inv->number.' reversed or refunded',
                ]);
                $left = round($left - $take, 2);
            }

            return 'reversed';
        }

        // Who earns now: the deal's owner on a staff plan / the deal's agent on an agent plan, for invoices dated from their start.
        if ($slot === 'rep') {
            $p = self::planFor($o->owner);
            $payee = ['user_id' => $o->owner_id, 'agent_id' => null];
        } else {
            $p = $o->agent ? self::agentPlan($o->agent) : null;
            $payee = ['user_id' => null, 'agent_id' => $o->agent_id];
        }
        if (! $p || $inv->date->lt($p['starts_on'])) {
            return 'none';
        }
        $plan = $p['plan'];
        $type = $o->type ?: 'new';
        $rate = $plan->rateFor($type);
        $earnedOn = self::paidOn($inv);

        // Above target: the part of this payment past the threshold earns the higher rate (reps only: agents have no targets).
        $above = 0.0;
        $hi = $slot === 'rep' ? $plan->aboveTargetRate($type) : null;
        if ($hi !== null) {
            $target = app(TargetService::class)->for($o->owner_id, [$earnedOn->copy()->startOfMonth()])['amount'];
            if ($target > 0) {
                $threshold = round($target * $plan->accelerator_from / 100, 2);
                $soFar = (float) Commission::query()->where('user_id', $o->owner_id)->whereNull('agent_id')->where('status', '!=', 'void')
                    ->whereBetween('earned_on', [$earnedOn->copy()->startOfMonth()->toDateString(), $earnedOn->copy()->endOfMonth()->toDateString()])->sum('base');
                $above = round(min($delta, max(0, $soFar + $delta - $threshold)), 2);
            }
        }
        $below = round($delta - $above, 2);
        $amount = round($below * $rate / 100 + $above * ($hi ?? $rate) / 100, 2);
        $pct = fn ($v) => rtrim(rtrim(number_format($v, 2), '0'), '.').'%';
        $note = $above > 0
            ? ($below > 0 ? $pct($rate).' on '.Crm::money($below).' + ' : '').$pct($hi).' above target on '.Crm::money($above)
            : $pct($rate).' · '.(Opportunity::TYPES[$type] ?? $type);

        Commission::query()->create($payee + [
            'plan_id' => $plan->id, 'opportunity_id' => $o->id, 'invoice_id' => $inv->id, 'deal_type' => $type,
            'base' => $delta, 'rate' => $delta > 0 ? round($amount / $delta * 100, 3) : $rate, 'amount' => $amount,
            'earned_on' => $earnedOn->toDateString(), 'status' => 'pending', 'note' => mb_substr($note, 0, 255),
        ]);

        return 'earned';
    }

    /**
     * What a payout run for the month would pay: every payee's unpaid rows earned up to the month end.
     *
     * @return Collection<int, array{key: string, user: ?User, agent: ?Agent, amount: float, rows: int, problem: ?string}>
     */
    public function preview(Carbon $month): Collection
    {
        $end = $month->copy()->endOfMonth()->toDateString();
        $rows = Commission::query()->with(['user', 'agent.supplier'])->where('status', 'pending')->whereDate('earned_on', '<=', $end)->get();

        return $rows->groupBy(fn ($c) => $c->agent_id ? 'a'.$c->agent_id : 'u'.$c->user_id)->map(function ($g, $key) {
            $first = $g->first();
            $amount = round((float) $g->sum('amount'), 2);
            $problem = null;
            if ($amount <= 0) {
                $problem = 'Nothing to pay (reversals cancel out what was earned); carried forward.';
            } elseif ($first->agent_id) {
                $problem = $first->agent ? null : 'The agent was deleted.';
            } elseif (! $first->user) {
                $problem = 'The rep\'s login was deleted.';
            } elseif (! ($e = Employee::forUser($first->user)) || ! $e->is_active) {
                $problem = 'No active employee record is linked to '.$first->user->name.' (link one in HR, then pay).';
            }

            return ['key' => $key, 'user' => $first->agent_id ? null : $first->user, 'agent' => $first->agent, 'amount' => $amount, 'rows' => $g->count(), 'problem' => $problem];
        })->sortBy(fn ($p) => $p['agent'] ? 'b'.$p['agent']->name : 'a'.($p['user']?->name ?? ''))->values();
    }

    /**
     * Pays the month: one payout per payee (salary input for reps, an approved supplier bill for agents).
     *
     * @return array{paid: list<CommissionPayout>, skipped: list<string>}
     */
    public function payMonth(Carbon $month, ?User $by): array
    {
        if (! Sales::can('setup', $by)) {
            throw ValidationException::withMessages(['month' => 'Only a sales admin can pay commission.']);
        }
        $month = $month->copy()->startOfMonth();
        if ($month->gt(now()->startOfMonth())) {
            throw ValidationException::withMessages(['month' => 'You can\'t pay a month that hasn\'t started.']);
        }
        $this->sync();
        $paid = [];
        $skipped = [];
        foreach ($this->preview($month) as $p) {
            if ($p['problem']) {
                $skipped[] = ($p['agent']?->label() ?? $p['user']?->name ?? 'Unknown').': '.$p['problem'];

                continue;
            }
            $paid[] = DB::transaction(fn () => $p['agent'] ? $this->payAgent($p['agent'], $month, $by) : $this->payRep($p['user'], $month, $by));
        }
        $paid = array_values(array_filter($paid));
        if (! $paid && ! $skipped) {
            throw ValidationException::withMessages(['month' => 'There is no unpaid commission up to the end of '.$month->format('F Y').'.']);
        }

        return ['paid' => $paid, 'skipped' => $skipped];
    }

    /** The rows a payout takes (locked), or empty when someone else paid them meanwhile. */
    private function takeRows(Carbon $month, ?int $userId, ?int $agentId): Collection
    {
        return Commission::query()->payee($userId, $agentId)->where('status', 'pending')
            ->whereDate('earned_on', '<=', $month->copy()->endOfMonth()->toDateString())->lockForUpdate()->get();
    }

    private function payRep(User $u, Carbon $month, ?User $by): ?CommissionPayout
    {
        $rows = $this->takeRows($month, $u->id, null);
        $amount = round((float) $rows->sum('amount'), 2);
        if ($rows->isEmpty() || $amount <= 0) {
            return null;
        }
        $e = Employee::forUser($u);
        $payout = CommissionPayout::query()->create(['user_id' => $u->id, 'period' => $month->toDateString(), 'amount' => $amount, 'method' => 'payroll',
            'status' => 'queued', 'created_by' => $by?->id]);
        $input = app(InputQueue::class)->add($e, self::PAYROLL_SOURCE, $payout->id, ['code' => 'COMM', 'amount' => $amount,
            'effective_date' => now()->toDateString(), 'notes' => 'Sales commission '.$month->format('F Y').' ('.$payout->number.')', 'created_by' => $by?->id]);
        $payout->update(['payroll_input_id' => $input->id]);
        Commission::query()->whereIn('id', $rows->pluck('id'))->update(['status' => 'paid', 'payout_id' => $payout->id]);
        Crm::notify($u, 'Commission for '.$month->format('F Y').': '.Crm::money($amount), 'Added to your next salary.',
            CommissionResource::getUrl('index', panel: 'admin'), 'success', 'heroicon-o-banknotes');

        return $payout;
    }

    private function payAgent(Agent $a, Carbon $month, ?User $by): ?CommissionPayout
    {
        $rows = $this->takeRows($month, null, $a->id);
        $amount = round((float) $rows->sum('amount'), 2);
        if ($rows->isEmpty() || $amount <= 0) {
            return null;
        }
        $supplier = app(AgentService::class)->supplierFor($a);
        $account = Account::systemId('sales_commission');
        if (! $account) {
            throw ValidationException::withMessages(['month' => 'The "Sales Rep Commissions" expense account (5070) is missing from the chart of accounts.']);
        }
        $payout = CommissionPayout::query()->create(['agent_id' => $a->id, 'period' => $month->toDateString(), 'amount' => $amount, 'method' => 'bill',
            'status' => 'queued', 'created_by' => $by?->id]);
        $docs = app(DocumentService::class);
        $bill = $docs->save(new Bill, [
            'contact_id' => $supplier->id, 'date' => now()->toDateString(), 'due_date' => now()->addDays(14)->toDateString(),
            'reference' => $payout->number, 'notes' => 'Sales commission for '.$month->format('F Y').' · '.$rows->count().' payment(s) on referred deals',
            'origin_type' => CommissionPayout::class, 'origin_id' => $payout->id,
            'lines' => [['account_id' => $account, 'description' => 'Sales commission '.$month->format('F Y'), 'quantity' => 1, 'unit_price' => $amount,
                'tax_rate_id' => $a->vat_registered ? TaxRate::query()->where('code', 'STD')->value('id') : null]],
        ], $by);
        $docs->approve($bill, $by);
        $payout->update(['bill_id' => $bill->id]);
        Commission::query()->whereIn('id', $rows->pluck('id'))->update(['status' => 'paid', 'payout_id' => $payout->id]);

        return $payout;
    }

    /** Undo a payout while the money hasn't gone: the payroll run isn't finalised / the bill isn't paid. */
    public function cancel(CommissionPayout $p, ?User $by): CommissionPayout
    {
        if (! Sales::can('setup', $by)) {
            throw ValidationException::withMessages(['payout' => 'Only a sales admin can cancel a payout.']);
        }
        if ($p->status === 'cancelled') {
            return $p;
        }

        return DB::transaction(function () use ($p, $by) {
            if ($p->method === 'payroll') {
                app(InputQueue::class)->remove(self::PAYROLL_SOURCE, $p->id); // refuses once in a finalised payroll
            } elseif ($p->bill && $p->bill->status !== 'void') {
                if ((float) $p->bill->amount_paid > 0 || (float) $p->bill->amount_credited > 0) {
                    throw ValidationException::withMessages(['payout' => 'Bill '.$p->bill->number.' is already (part) paid. Reverse the payment first.']);
                }
                app(DocumentService::class)->void($p->bill);
            }
            Commission::query()->where('payout_id', $p->id)->update(['status' => 'pending', 'payout_id' => null]);
            $p->update(['status' => 'cancelled', 'cancelled_by' => $by?->id, 'cancelled_at' => now()]);

            return $p->fresh();
        });
    }

    /**
     * Totals for one payee: this month, unpaid, paid this year.
     *
     * @return array{month: float, unpaid: float, year: float}
     */
    public static function totals(?int $userId, ?int $agentId): array
    {
        $q = fn () => Commission::query()->payee($userId, $agentId)->where('status', '!=', 'void');

        return [
            'month' => round((float) $q()->whereBetween('earned_on', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->sum('amount'), 2),
            'unpaid' => round((float) $q()->where('status', 'pending')->sum('amount'), 2),
            'year' => round((float) $q()->where('status', 'paid')->whereYear('earned_on', now()->year)->sum('amount'), 2),
        ];
    }
}
