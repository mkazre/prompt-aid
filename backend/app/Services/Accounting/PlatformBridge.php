<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\TaxRate;
use App\Models\LedgerEntry;
use App\Models\Payout;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the marketplace into Prompt Aid's books.
 *
 * The marketplace keeps its own sub-ledger (ledger_entries: what each provider is owed and what the platform earned,
 * see App\Services\Finance\LedgerPoster). This bridge turns those lines into balanced journals:
 *
 *   Online payment R500 for a doctor consult, 15% commission, R20 patient fee:
 *     Dr Payment Gateway Clearing      500.00
 *        Cr Provider Balances Payable   408.00   (contact: the doctor)
 *        Cr Commission — Doctor Consults 72.00
 *        Cr Patient Service Fees          20.00
 *   Cash the provider kept:   Dr Provider Balances Payable (they hold our share) — nets to what they owe us.
 *   Refund:                   the mirror image, Cr Payment Gateway Clearing.
 *   Payout batch generated:   Dr Provider Balances Payable / Cr Provider Payouts in Transit
 *   Payout marked paid:       Dr Provider Payouts in Transit / Cr Business Current Account
 *   Payout failed after paid: the bank leg is reversed (money came back).
 *   Admin adjustments:        provider credited → Dr Provider Adjustments (expense); platform → Suspense (to review).
 *   No provider (subscriptions, practice software): Cr the matching revenue account.
 *
 * When Prompt Aid is VAT registered (Accounting settings), platform income is treated as VAT-inclusive and the 15%
 * output VAT is split out. Gateway money is matched to the bank when the gateway settles (Banking → import).
 *
 * Every line is posted once: ledger_entries.gl_journal_id marks it (0 = nothing to post). Safe to re-run.
 */
class PlatformBridge
{
    public const SERVICE_COMMISSION = [
        'consult' => 'commission_consult', 'appointment' => 'commission_appointment', 'shuttle' => 'commission_shuttle',
        'pharmacy' => 'commission_pharmacy', 'lab' => 'commission_lab',
    ];

    public function __construct(private Ledger $ledger) {}

    public static function available(): bool
    {
        return Schema::hasTable('ledger_entries') && Schema::hasColumn('ledger_entries', 'gl_journal_id') && Schema::hasTable('acc_accounts');
    }

    /**
     * Post whatever is waiting. Returns ['journals' => n, 'lines' => n, 'payouts' => n].
     */
    public function run(int $limit = 500): array
    {
        $out = ['journals' => 0, 'lines' => 0, 'payouts' => 0];
        if (! self::available()) {
            return $out;
        }
        $settings = AccountingSetting::current();
        if (! $settings->platform_posting_enabled) {
            return $out;
        }
        ChartOfAccounts::ensure();
        $errors = [];

        $from = $settings->platform_posting_from ? Carbon::parse($settings->platform_posting_from)->startOfDay() : null;
        $rows = LedgerEntry::query()->whereNull('gl_journal_id')
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->orderBy('id')->limit($limit)->get();

        foreach ($this->batches($rows) as $batch) {
            try {
                $n = $this->postBatch($batch, $settings);
                $out['journals'] += $n ? 1 : 0;
                $out['lines'] += $batch->count();
            } catch (\Throwable $e) {
                $errors[] = 'Sub-ledger #'.$batch->first()->id.': '.$e->getMessage();
                Log::warning('[Accounting] platform posting failed for ledger entry '.$batch->first()->id.': '.$e->getMessage());
            }
        }

        try {
            $out['payouts'] = $this->postPayoutBankLegs($settings, $from);
        } catch (\Throwable $e) {
            $errors[] = 'Payouts: '.$e->getMessage();
        }

        $settings->forceFill([
            'platform_last_run_at' => now(),
            'platform_last_error' => $errors ? mb_substr(implode(' | ', array_unique($errors)), 0, 500) : null,
        ])->saveQuietly();

        return $out;
    }

    /** Bring in history from $from (keeps going until everything is posted, within a time budget). */
    public function backfill(string $from, int $maxSeconds = 50): array
    {
        $settings = AccountingSetting::current();
        $settings->update(['platform_posting_from' => Carbon::parse($from)->toDateString(), 'platform_posting_enabled' => true]);
        $total = ['journals' => 0, 'lines' => 0, 'payouts' => 0];
        $started = microtime(true);
        do {
            $r = $this->run(500);
            foreach ($total as $k => $v) {
                $total[$k] = $v + $r[$k];
            }
        } while (($r['lines'] > 0 || $r['journals'] > 0) && microtime(true) - $started < $maxSeconds);
        $total['pending'] = $this->pendingCount();

        return $total;
    }

    public function pendingCount(): int
    {
        if (! self::available()) {
            return 0;
        }
        $from = AccountingSetting::current()->platform_posting_from;

        return LedgerEntry::query()->whereNull('gl_journal_id')
            ->when($from, fn ($q) => $q->where('created_at', '>=', Carbon::parse($from)->startOfDay()))->count();
    }

    /** @return Collection<int, Collection<int, LedgerEntry>> */
    protected function batches(Collection $rows): Collection
    {
        return $rows->groupBy(function (LedgerEntry $e) {
            $class = match ($e->entry_type) {
                'refund_reversal' => 'refund',
                'payout' => 'payout',
                'adjustment' => 'adjustment',
                default => 'capture',
            };
            $date = Carbon::parse($e->created_at ?? now())->toDateString();
            $group = match (true) {
                $class === 'payout' => 'payout:'.$e->source_id.':'.$e->component,
                $class === 'adjustment' || ! $e->group_key => 'single:'.$e->id,
                default => $e->group_key,
            };

            return $group.'|'.$class.'|'.$date;
        })->values();
    }

    /** Post one batch of sub-ledger lines as a journal. Returns the journal id (0 = nothing to post). */
    protected function postBatch(Collection $batch, AccountingSetting $settings): int
    {
        $first = $batch->first();
        $class = match ($first->entry_type) {
            'refund_reversal' => 'refund', 'payout' => 'payout', 'adjustment' => 'adjustment', default => 'capture',
        };
        $vat = $settings->vat_registered ? TaxRate::query()->where('code', 'STD')->first() : null;
        $vatOutput = $vat ? Account::system('vat_output') : null;
        $providerPayables = Account::system('provider_payables');

        $lines = [];
        $net = 0; // credits − debits, in cents
        $hasProvider = false;
        foreach ($batch as $e) {
            $cents = Money::cents((string) $e->amount);
            if ($cents === 0) {
                continue;
            }
            $desc = $e->description ?: ucfirst(str_replace('_', ' ', $e->entry_type));
            if ($e->account_type === 'platform') {
                $account = $this->platformAccount($e);
                $abs = abs($cents);
                $tax = ($vat && $vat->rate > 0 && $this->isTaxableIncome($account)) ? (int) round($abs * $vat->rate / (100 + $vat->rate)) : 0;
                $side = $cents > 0 ? 'credit' : 'debit';
                $lines[] = ['account_id' => $account->id, $side => ($abs - $tax) / 100, 'description' => $desc, 'tax_rate_id' => $vat && $tax ? $vat->id : null];
                if ($tax) {
                    $lines[] = ['account_id' => $vatOutput->id, $side => $tax / 100, 'description' => 'VAT', 'tax_rate_id' => $vat->id,
                        'tax_base' => ($cents > 0 ? 1 : -1) * ($abs - $tax) / 100];
                }
            } else {
                $hasProvider = true;
                $contact = Contact::forParty($e->account_type, (int) $e->account_id);
                $lines[] = ['account_id' => $providerPayables->id, 'contact_id' => $contact->id, ($cents > 0 ? 'credit' : 'debit') => abs($cents) / 100, 'description' => $desc];
            }
            $net += $cents;
        }

        $ids = $batch->pluck('id')->all();
        if (! $lines) {
            LedgerEntry::query()->whereIn('id', $ids)->update(['gl_journal_id' => 0]);

            return 0;
        }

        if ($net !== 0) {
            $key = match ($class) {
                'payout' => 'payouts_in_transit',
                'adjustment' => $hasProvider ? 'provider_adjustments' : 'suspense',
                default => 'gateway_clearing',
            };
            $contactId = $hasProvider ? ($lines[array_key_last(array_filter($lines, fn ($l) => isset($l['contact_id'])))]['contact_id'] ?? null) : null;
            $lines[] = ['account_id' => Account::system($key)->id, ($net > 0 ? 'debit' : 'credit') => abs($net) / 100,
                'contact_id' => in_array($key, ['payouts_in_transit', 'provider_adjustments'], true) ? $contactId : null,
                'description' => match ($key) {
                    'gateway_clearing' => $class === 'refund' ? 'Refunded to the patient' : 'Paid by the patient',
                    'payouts_in_transit' => 'Provider payout',
                    'provider_adjustments' => 'Adjustment',
                    default => 'To review',
                }];
        }

        $date = Carbon::parse($first->created_at ?? now())->startOfDay();
        $memoDate = '';
        $open = $this->ledger->firstOpenDate();
        if ($open && $date->lt($open)) {
            $memoDate = ' (activity of '.$date->format('j M Y').', books locked)';
            $date = $open;
        }

        return DB::transaction(function () use ($batch, $lines, $date, $class, $first, $ids, $memoDate) {
            // Lock and re-check, so two runners never post the same lines.
            $still = LedgerEntry::query()->whereIn('id', $ids)->whereNull('gl_journal_id')->lockForUpdate()->pluck('id')->all();
            if (count($still) !== count($ids)) {
                return 0;
            }
            $entry = $this->ledger->post([
                'date' => $date, 'reference' => $this->reference($first),
                'memo' => $this->memo($batch, $class).$memoDate,
                'source_type' => JournalEntry::SOURCE_PLATFORM, 'source_id' => $first->id, 'source_event' => 'le:'.min($ids),
            ], $lines);
            LedgerEntry::query()->whereIn('id', $ids)->update(['gl_journal_id' => $entry->id]);

            return $entry->id;
        });
    }

    protected function platformAccount(LedgerEntry $e): Account
    {
        $component = $e->entry_type === 'refund_reversal' ? ($e->component ?: 'earning') : $e->entry_type;
        $service = (string) $e->service_type;
        $key = match ($component) {
            'commission' => self::SERVICE_COMMISSION[$service] ?? 'commission_other',
            'fee' => 'patient_fees',
            'earning' => match ($service) {
                'subscription' => 'subscription_income',
                'practice_subscription' => 'practice_subscription_income',
                default => 'direct_revenue',
            },
            'adjustment' => 'platform_adjustments',
            default => 'suspense',
        };

        return Account::system($key);
    }

    protected function isTaxableIncome(Account $a): bool
    {
        return $a->type === 'income';
    }

    protected function reference(LedgerEntry $e): string
    {
        $meta = is_array($e->meta) ? $e->meta : [];

        return (string) ($meta['reference'] ?? $meta['order_no'] ?? $meta['ride_ref'] ?? ($e->group_key ?: ($e->source_type.' '.$e->source_id)));
    }

    protected function memo(Collection $batch, string $class): string
    {
        $first = $batch->first();
        $what = $batch->firstWhere('account_type', '!=', 'platform')?->description ?? $first->description ?? 'Platform activity';
        $what = preg_replace('/^(Prompt Aid commission|Commission|Patient fee|Refund \([a-z]+\)) — /', '', (string) $what);

        return match ($class) {
            'refund' => 'Platform refund — '.$what,
            'payout' => 'Provider payout — '.$what,
            'adjustment' => 'Platform adjustment — '.$what,
            default => 'Platform sale — '.$what,
        };
    }

    /** Payouts marked paid (money left the bank) and paid payouts that bounced (money came back). */
    protected function postPayoutBankLegs(AccountingSetting $settings, ?Carbon $from): int
    {
        if (! Schema::hasTable('payouts')) {
            return 0;
        }
        $bankId = $settings->default_bank_account_id;
        if (! $bankId) {
            throw new \RuntimeException('Set the default bank account in Accounting settings so provider payouts can be posted.');
        }
        $transit = Account::system('payouts_in_transit');
        $posted = 0;

        $done = JournalEntry::query()->where('source_type', JournalEntry::SOURCE_PAYOUT)->where('source_event', 'paid')->pluck('source_id')->all();
        $paid = Payout::query()->whereNotNull('paid_at')->whereIn('status', ['paid', 'failed', 'cancelled'])
            ->when($from, fn ($q) => $q->where('paid_at', '>=', $from))
            ->when($done, fn ($q) => $q->whereNotIn('id', $done))
            ->orderBy('id')->limit(500)->get();
        foreach ($paid as $p) {
            // Only once the payout itself is in the books (otherwise the transit account would go negative).
            $postedPayout = LedgerEntry::query()->where('idempotency_key', 'payout:'.$p->id)->where('gl_journal_id', '>', 0)->exists();
            if (! $postedPayout) {
                continue;
            }
            $contact = Contact::forParty($p->account_type, (int) $p->account_id);
            $date = $this->openDate(Carbon::parse($p->paid_at));
            $this->ledger->post([
                'date' => $date, 'reference' => $p->bank_reference ?: $p->reference,
                'memo' => 'Provider payout paid — '.$contact->name.' ('.$p->reference.')',
                'source_type' => JournalEntry::SOURCE_PAYOUT, 'source_id' => $p->id, 'source_event' => 'paid',
            ], [
                ['account_id' => $transit->id, 'contact_id' => $contact->id, 'debit' => (float) $p->amount, 'description' => 'Payout '.$p->reference],
                ['account_id' => $bankId, 'contact_id' => $contact->id, 'credit' => (float) $p->amount, 'description' => 'Payout '.$p->reference],
            ]);
            $posted++;
        }

        // Paid, then failed: the bank returned the money.
        $bounced = Payout::query()->whereIn('status', ['failed', 'cancelled'])->whereNotNull('paid_at')
            ->whereIn('id', JournalEntry::query()->where('source_type', JournalEntry::SOURCE_PAYOUT)->where('source_event', 'paid')->where('status', 'posted')->select('source_id'))
            ->whereNotIn('id', JournalEntry::query()->where('source_type', JournalEntry::SOURCE_PAYOUT)->where('source_event', 'paid_returned')->select('source_id'))
            ->limit(200)->get();
        foreach ($bounced as $p) {
            $paidEntry = JournalEntry::query()->where('source_type', JournalEntry::SOURCE_PAYOUT)->where('source_id', $p->id)->where('source_event', 'paid')->first();
            $this->ledger->reverse($paidEntry, $this->openDate(Carbon::parse($p->updated_at ?? now()))->toDateString(), null, [
                'memo' => 'Provider payout returned — '.($p->failed_reason ?: $p->reference),
                'source_type' => JournalEntry::SOURCE_PAYOUT, 'source_id' => $p->id, 'source_event' => 'paid_returned',
            ]);
            $posted++;
        }

        return $posted;
    }

    protected function openDate(Carbon $date): Carbon
    {
        $open = $this->ledger->firstOpenDate();

        return $open && $date->copy()->startOfDay()->lt($open) ? $open : $date->copy()->startOfDay();
    }
}
