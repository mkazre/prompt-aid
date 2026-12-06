<?php

namespace App\Services\Crm;

use App\Filament\Resources\Crm\Proposals\ProposalResource;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Estimate;
use App\Models\Accounting\Invoice;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadStatus;
use App\Models\Crm\Proposal;
use App\Models\User;
use App\Services\Accounting\DocumentService;
use App\Services\Accounting\EstimateService;
use App\Services\Accounting\LineMath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Proposals: draft → sent → viewed → accepted / declined / expired; accepted ones become accounting quotes or invoices. */
class ProposalService
{
    public function __construct(private ActivityService $activities) {}

    public function save(Proposal $p, array $d, ?User $by): Proposal
    {
        if ($p->exists && ! $p->isEditable()) {
            throw ValidationException::withMessages(['subject' => 'This proposal has been decided or invoiced and can no longer be changed.']);
        }
        if (empty($d['lead_id']) && empty($d['contact_id'])) {
            throw ValidationException::withMessages(['contact_id' => 'Choose a customer or a lead.']);
        }
        if (trim((string) ($d['subject'] ?? '')) === '') {
            throw ValidationException::withMessages(['subject' => 'Give the proposal a subject.']);
        }
        $date = $d['date'] ?? now()->toDateString();
        if (! empty($d['valid_until']) && Carbon::parse($d['valid_until'])->lt(Carbon::parse($date))) {
            throw ValidationException::withMessages(['valid_until' => 'Valid until must be on or after the proposal date.']);
        }
        [$rows, $sub, $vat, $total] = LineMath::compute(array_map(fn ($l) => $l + ['quantity' => 1], $d['lines'] ?? []), false);
        $items = array_values($d['lines'] ?? []);

        return DB::transaction(function () use ($p, $d, $by, $rows, $sub, $vat, $total, $items, $date) {
            $p->fill([
                'subject' => trim($d['subject']), 'lead_id' => $d['lead_id'] ?? null,
                'contact_id' => $d['contact_id'] ?? null, 'to_name' => $d['to_name'] ?? null, 'to_email' => isset($d['to_email']) ? Str::lower(trim((string) $d['to_email'])) ?: null : null,
                'date' => $date, 'valid_until' => $d['valid_until'] ?? Carbon::parse($date)->addDays((int) (AccountingSetting::current()->proposal_valid_days ?: 30))->toDateString(),
                'content' => $d['content'] ?? null, 'terms' => $d['terms'] ?? null, 'assigned_to' => $d['assigned_to'] ?? $p->assigned_to ?? $by?->id,
                'subtotal' => $sub, 'vat_total' => $vat, 'total' => $total,
            ]);
            if (! $p->exists) {
                $p->status = 'draft';
                $p->created_by = $by?->id;
            }
            $p->save();
            if (! $p->number) {
                $p->update(['number' => (AccountingSetting::current()->proposal_prefix ?: 'PRO-').str_pad((string) $p->id, 5, '0', STR_PAD_LEFT)]);
            }
            $p->lines()->delete();
            foreach ($rows as $i => $r) {
                $p->lines()->create($r + ['item_id' => $items[$i]['item_id'] ?? null]);
            }

            return $p->fresh(['lines', 'lead', 'customer']);
        });
    }

    /** Marks it sent and emails the link (when email is set up). Returns true if an email went out. */
    public function send(Proposal $p, ?string $to, ?string $message, ?User $by): bool
    {
        if (! in_array($p->status, ['draft', 'sent', 'viewed', 'expired'], true)) {
            throw ValidationException::withMessages(['to' => 'Only draft or open proposals can be sent.']);
        }
        if ($p->valid_until && $p->valid_until->lt(now()->startOfDay())) {
            throw ValidationException::withMessages(['to' => 'The proposal has expired: change "valid until" first.']);
        }
        $emailed = false;
        if ($to && CrmMailer::configured()) {
            app(CrmMailer::class)->sendLink($to, 'Proposal '.$p->number.': '.$p->subject, 'Please find our proposal "'.$p->subject.'". You can read it, and accept or decline it online.',
                'View the proposal', $p->publicUrl(), $message);
            $emailed = true;
        }
        $p->update(['status' => $p->status === 'viewed' ? 'viewed' : 'sent', 'sent_at' => now(), 'to_email' => $to ? Str::lower($to) : $p->to_email]);
        $this->logOn($p, 'email', 'Proposal '.$p->number.' sent'.($emailed ? ' to '.$to : ' (link shared)'), $by);
        if ($p->lead && $p->lead->isOpen()) {
            $target = LeadStatus::query()->where('is_active', true)->where('name', 'Proposal sent')->first();
            if ($target && ($p->lead->status?->sort ?? 0) < $target->sort) {
                app(LeadService::class)->move($p->lead, $target->id, null, $by);
            }
        }

        return $emailed;
    }

    /** The customer opened the link. */
    public function viewed(Proposal $p): void
    {
        if ($p->status === 'sent') {
            $p->update(['status' => 'viewed', 'viewed_at' => now()]);
            $this->logOn($p, 'system', 'Proposal '.$p->number.' opened by the customer', null);
            Crm::notify($p->assignee, 'Proposal viewed: '.$p->number, $p->recipientName().' opened "'.$p->subject.'".', ProposalResource::getUrl('edit', ['record' => $p->id], panel: 'admin'));
        }
    }

    public function accept(Proposal $p, array $d, ?string $ip): Proposal
    {
        $this->assertOpen($p);
        if (trim((string) ($d['name'] ?? '')) === '') {
            throw ValidationException::withMessages(['name' => 'Type your full name.']);
        }
        if (! Crm::validSignature($d['signature'] ?? null)) {
            throw ValidationException::withMessages(['signature' => 'Please sign in the box.']);
        }
        $p->update(['status' => 'accepted', 'decided_at' => now(), 'signer_name' => mb_substr(trim($d['name']), 0, 120),
            'signer_email' => isset($d['email']) ? mb_substr(Str::lower(trim((string) $d['email'])), 0, 190) ?: null : null, 'signature' => $d['signature'], 'signer_ip' => $ip]);
        $this->logOn($p, 'system', 'Proposal '.$p->number.' ACCEPTED by '.$p->signer_name, null);
        Crm::notify(collect([$p->assignee, $p->creator])->filter(), 'Proposal accepted: '.$p->number, $p->recipientName().' accepted "'.$p->subject.'" ('.Crm::money($p->total).').',
            ProposalResource::getUrl('edit', ['record' => $p->id], panel: 'admin'), 'success', 'heroicon-o-check-badge');
        $this->toOpportunity($p);

        return $p;
    }

    public function decline(Proposal $p, ?string $reason, ?string $ip): Proposal
    {
        $this->assertOpen($p);
        $p->update(['status' => 'declined', 'decided_at' => now(), 'decline_reason' => $reason ? mb_substr(trim($reason), 0, 255) : null, 'signer_ip' => $ip]);
        $this->logOn($p, 'system', 'Proposal '.$p->number.' declined'.($reason ? ': '.$reason : ''), null);
        Crm::notify(collect([$p->assignee, $p->creator])->filter(), 'Proposal declined: '.$p->number, $p->recipientName().($reason ? ': '.$reason : ''),
            ProposalResource::getUrl('edit', ['record' => $p->id], panel: 'admin'), 'danger', 'heroicon-o-x-circle');

        return $p;
    }

    /** Staff record the decision themselves (accepted on the phone, by email…) or void / reopen it. */
    public function setStatus(Proposal $p, string $status, ?User $by, ?string $note = null): Proposal
    {
        if (! in_array($status, ['draft', 'accepted', 'declined', 'void'], true)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }
        if ($p->estimate_id || $p->invoice_id) {
            throw ValidationException::withMessages(['status' => 'This proposal has already been turned into a quote or invoice.']);
        }
        $p->update(['status' => $status, 'decided_at' => in_array($status, ['accepted', 'declined'], true) ? now() : null,
            'decline_reason' => $status === 'declined' ? $note : ($status === 'draft' ? null : $p->decline_reason)]
            + ($status === 'draft' ? ['signer_name' => null, 'signer_email' => null, 'signature' => null, 'signer_ip' => null] : []));
        $this->logOn($p, 'system', 'Proposal '.$p->number.' marked '.Proposal::STATUSES[$status].' by '.($by?->name ?? 'staff').($note ? ': '.$note : ''), $by);
        if ($status === 'accepted') {
            $this->toOpportunity($p);
        }

        return $p;
    }

    /** Accepted proposal → accounting quote (keeps the lines; accounts can still be chosen there). */
    public function toQuote(Proposal $p, ?User $by): Estimate
    {
        $this->assertConvertible($p);

        return DB::transaction(function () use ($p, $by) {
            $e = app(EstimateService::class)->save(new Estimate(['kind' => 'quote']), [
                'kind' => 'quote', 'contact_id' => $p->contact_id, 'date' => now()->toDateString(), 'expiry_date' => $p->valid_until?->toDateString(),
                'reference' => $p->number, 'title' => $p->subject, 'terms' => $p->terms, 'origin_type' => Proposal::class, 'origin_id' => $p->id,
                'lines' => $p->lines->map(fn ($l) => $l->only(['account_id', 'tax_rate_id', 'description', 'quantity', 'unit_price', 'discount_percent']))->all(),
            ], $by);
            if ($p->status === 'accepted') {
                app(EstimateService::class)->setStatus($e, 'accepted');
            }
            $p->update(['estimate_id' => $e->id]);
            $this->logOn($p, 'system', 'Proposal '.$p->number.' → quote '.$e->number, $by);

            return $e;
        });
    }

    /** Accepted proposal → draft invoice (approve it in Accounting). Every line needs an income account. */
    public function toInvoice(Proposal $p, ?User $by): Invoice
    {
        $this->assertConvertible($p);
        foreach ($p->lines as $i => $l) {
            if (! $l->account_id) {
                throw ValidationException::withMessages(['lines' => 'Choose an income account on every line first (line '.($i + 1).': "'.$l->description.'").']);
            }
        }
        $date = now()->toDateString();

        return DB::transaction(function () use ($p, $by, $date) {
            $inv = app(DocumentService::class)->save(new Invoice, [
                'contact_id' => $p->contact_id, 'date' => $date, 'due_date' => now()->addDays((int) AccountingSetting::current()->invoice_due_days)->toDateString(),
                'reference' => $p->number, 'notes' => $p->subject, 'origin_type' => Proposal::class, 'origin_id' => $p->id,
                'lines' => $p->lines->map(fn ($l) => [
                    'account_id' => $l->account_id, 'tax_rate_id' => $l->tax_rate_id,
                    'description' => $l->description.($l->discount_percent > 0 ? ' (less '.rtrim(rtrim(number_format($l->discount_percent, 2), '0'), '.').'% discount)' : ''),
                    'quantity' => $l->discount_percent > 0 ? 1 : $l->quantity, 'unit_price' => $l->discount_percent > 0 ? $l->line_total : $l->unit_price,
                ])->all(),
            ], $by);
            $p->update(['invoice_id' => $inv->id]);
            $this->logOn($p, 'system', 'Proposal '.$p->number.' → invoice '.($inv->number ?: 'draft'), $by);

            return $inv;
        });
    }

    public function duplicate(Proposal $p, ?User $by): Proposal
    {
        $p->loadMissing('lines');

        return $this->save(new Proposal, ['subject' => $p->subject.' (copy)', 'lead_id' => $p->lead_id, 'contact_id' => $p->contact_id, 'to_name' => $p->to_name, 'to_email' => $p->to_email,
            'content' => $p->content, 'terms' => $p->terms, 'assigned_to' => $p->assigned_to,
            'lines' => $p->lines->map(fn ($l) => $l->only(['item_id', 'account_id', 'tax_rate_id', 'description', 'quantity', 'unit_price', 'discount_percent']))->all()], $by);
    }

    /** Tick: open proposals past their date expire. */
    public function expireOld(): int
    {
        return Proposal::query()->whereIn('status', Proposal::OPEN)->whereNotNull('valid_until')->whereDate('valid_until', '<', now()->toDateString())->update(['status' => 'expired']);
    }

    private function assertOpen(Proposal $p): void
    {
        if (! $p->isOpenForDecision()) {
            throw ValidationException::withMessages(['proposal' => match (true) {
                $p->status === 'accepted' => 'This proposal has already been accepted.',
                $p->status === 'declined' => 'This proposal has already been declined.',
                $p->status === 'draft' => 'This proposal is not ready yet.',
                default => 'This proposal is no longer open. Please ask us for an updated one.',
            }]);
        }
    }

    private function assertConvertible(Proposal $p): void
    {
        if ($p->estimate_id || $p->invoice_id) {
            throw ValidationException::withMessages(['proposal' => 'Already turned into '.($p->invoice_id ? 'an invoice' : 'a quote').'.']);
        }
        if (in_array($p->status, ['declined', 'void'], true)) {
            throw ValidationException::withMessages(['proposal' => 'A declined or void proposal can\'t be invoiced.']);
        }
        if (! $p->contact_id) {
            throw ValidationException::withMessages(['proposal' => 'Convert the lead to a customer first (Leads → Won).']);
        }
        $p->loadMissing('lines');
    }

    /** An accepted proposal can close its sales opportunity as won (never blocks the acceptance itself). */
    private function toOpportunity(Proposal $p): void
    {
        try {
            if (\App\Services\Sales\Sales::ready() && $p->opportunity_id) {
                app(\App\Services\Sales\OpportunityService::class)->proposalAccepted($p->fresh());
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function logOn(Proposal $p, string $kind, string $summary, ?User $by): void
    {
        if ($p->contact_id) {
            $this->activities->log('customer', $p->contact_id, $kind, $summary, null, $by);
        } elseif ($p->lead_id) {
            $this->activities->log('lead', $p->lead_id, $kind, $summary, null, $by);
        }
    }
}
