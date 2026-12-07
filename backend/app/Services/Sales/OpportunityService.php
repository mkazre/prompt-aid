<?php

namespace App\Services\Sales;

use App\Filament\Resources\Sales\Approvals\ApprovalResource;
use App\Filament\Resources\Sales\Opportunities\OpportunityResource;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Crm\Item;
use App\Models\Crm\Lead;
use App\Models\Crm\Proposal;
use App\Models\Sales\Approval;
use App\Models\Sales\Opportunity;
use App\Models\Sales\PriceBook;
use App\Models\Sales\PriceBookEntry;
use App\Models\Sales\Stage;
use App\Models\Sales\StageHistory;
use App\Models\User;
use App\Services\Crm\ActivityService;
use App\Services\Crm\Crm;
use App\Services\Crm\ProposalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opportunities: create and edit (with price-book products and discount checks), move through stages, win / lose,
 * discount approvals, and the proposal that quotes the deal.
 */
class OpportunityService
{
    public const FIELDS = ['name', 'contact_id', 'owner_id', 'stage_id', 'type', 'source_id', 'price_book_id', 'amount', 'probability', 'forecast_category', 'close_date', 'next_step', 'description'];

    public function __construct(private ActivityService $activities) {}

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    // ------------------------------------------------------------------ pricing

    public function entry(?int $itemId, ?int $bookId): ?PriceBookEntry
    {
        return $itemId && $bookId ? PriceBookEntry::query()->where('price_book_id', $bookId)->where('item_id', $itemId)->where('is_active', true)->first() : null;
    }

    /** List price of a product in a price book (falls back to the catalogue price). */
    public function listPrice(?int $itemId, ?int $bookId): ?float
    {
        if (! $itemId) {
            return null;
        }

        return $this->entry($itemId, $bookId)?->unit_price ?? Item::query()->whereKey($itemId)->value('unit_price');
    }

    /** The discount a rep may give on a product without approval. */
    public function repLimitFor(?int $itemId, ?int $bookId): float
    {
        $e = $this->entry($itemId, $bookId);

        return $e && $e->max_discount !== null ? (float) $e->max_discount : Sales::repLimit();
    }

    // ------------------------------------------------------------------ create / edit

    public function save(Opportunity $o, array $d, ?User $by): Opportunity
    {
        if ($o->exists && ! $o->isOpen()) {
            $this->fail('name', 'This opportunity is closed. Reopen it to change it.');
        }
        if ($o->exists && $by && ! Sales::mayEdit($o, $by)) {
            $this->fail('name', 'Only the owner or a sales manager can change this opportunity.');
        }
        $name = trim((string) ($d['name'] ?? ''));
        if ($name === '') {
            $this->fail('name', 'Give the opportunity a name, e.g. "Sunrise Practice: 3 doctors on Prompt Aid".');
        }
        $customer = Contact::query()->find($d['contact_id'] ?? $o->contact_id);
        if (! $customer || ! in_array($customer->type, ['customer', 'both'], true)) {
            $this->fail('contact_id', 'Choose the customer.');
        }
        if (empty($d['close_date'])) {
            $this->fail('close_date', 'When do you expect to close it?');
        }
        $manager = $by ? Sales::can('manage', $by) : true;
        $ownerId = (int) ($d['owner_id'] ?? $o->owner_id ?? $by?->id);
        if (! $manager && $ownerId !== $by?->id) {
            $this->fail('owner_id', 'Only a sales manager can give a deal to someone else.');
        }
        $owner = User::query()->find($ownerId);
        if (! $owner || ! Sales::can('view', $owner)) {
            $this->fail('owner_id', 'The owner must be on the sales team.');
        }
        $stage = Stage::query()->find($d['stage_id'] ?? $o->stage_id ?? Stage::firstOpenId());
        if (! $stage || $stage->isClosed()) {
            $this->fail('stage_id', 'Choose an open stage. Use "Won" or "Lost" to close the deal.');
        }
        $bookId = ! empty($d['price_book_id']) ? (int) $d['price_book_id'] : ($o->price_book_id ?? PriceBook::forSegment($customer->segment)?->id);
        // Territory: a manager may choose one; blank (or a rep) follows the customer's territory.
        $customerChanged = ! $o->exists || (int) $o->contact_id !== $customer->id;
        if ($manager && ! empty($d['territory_id'])) {
            $territoryId = (int) $d['territory_id'];
            if (! \App\Models\Sales\Territory::query()->whereKey($territoryId)->exists()) {
                $this->fail('territory_id', 'Choose a territory.');
            }
        } elseif ($manager && array_key_exists('territory_id', $d) || $customerChanged || ! $o->territory_id) {
            $territoryId = app(TerritoryService::class)->territoryIdFor($customer);
        } else {
            $territoryId = $o->territory_id;
        }

        // Products: list price comes from the price book (only a manager may change it); discount is checked against the limits.
        $lines = [];
        foreach (array_values($d['lines'] ?? []) as $i => $l) {
            $itemId = ! empty($l['item_id']) ? (int) $l['item_id'] : null;
            $item = $itemId ? Item::query()->find($itemId) : null;
            $qty = round((float) ($l['quantity'] ?? 1), 2);
            if ($qty <= 0) {
                $this->fail("lines.$i.quantity", 'Quantity must be more than 0.');
            }
            $book = $this->listPrice($itemId, $bookId);
            $list = $book !== null && ! $manager ? $book : round((float) ($l['list_price'] ?? $book ?? 0), 2);
            if ($list < 0) {
                $this->fail("lines.$i.list_price", 'Price can\'t be negative.');
            }
            $disc = round(min(max((float) ($l['discount_percent'] ?? 0), 0), 100), 2);
            $desc = trim((string) ($l['description'] ?? '')) ?: ($item?->name ?? '');
            if ($desc === '') {
                $this->fail("lines.$i.description", 'Describe the line or choose a product.');
            }
            $lines[] = ['item_id' => $itemId, 'description' => mb_substr($desc, 0, 255), 'quantity' => $qty, 'list_price' => $list, 'discount_percent' => $disc,
                'line_total' => round($qty * $list * (1 - $disc / 100), 2), 'tax_rate_id' => $l['tax_rate_id'] ?? $item?->tax_rate_id, 'account_id' => $l['account_id'] ?? $item?->account_id,
                'position' => $i, 'limit' => $this->repLimitFor($itemId, $bookId)];
        }
        $amount = $lines ? round(array_sum(array_column($lines, 'line_total')), 2) : round(max((float) ($d['amount'] ?? 0), 0), 2);
        $maxDisc = $lines ? max(array_column($lines, 'discount_percent')) : 0.0;
        $overLimit = collect($lines)->contains(fn ($l) => $l['discount_percent'] > $l['limit'] + 0.001);

        $probability = isset($d['probability']) && $d['probability'] !== '' && $d['probability'] !== null ? (int) min(max((int) $d['probability'], 0), 99) : null;
        $category = $d['forecast_category'] ?? null;
        if ($category !== null && ! in_array($category, ['pipeline', 'best_case', 'commit', 'omitted'], true)) {
            $category = null;
        }

        // The referring agent: only a manager changes it (reps keep what is there; a lead brings its own).
        $campaignId = $o->campaign_id ?? null;
        if (array_key_exists('campaign_id', $d) && $manager && \App\Services\Marketing\Marketing::ready()) {
            $campaignId = ! empty($d['campaign_id']) && \App\Models\Marketing\Campaign::query()->whereKey((int) $d['campaign_id'])->exists() ? (int) $d['campaign_id'] : null;
        }
        $agentId = $o->agent_id;
        if (array_key_exists('agent_id', $d) && $manager) {
            $agentId = ! empty($d['agent_id']) && \App\Models\Sales\Agent::query()->whereKey((int) $d['agent_id'])->exists() ? (int) $d['agent_id'] : null;
        }

        return DB::transaction(function () use ($o, $d, $by, $name, $customer, $ownerId, $stage, $bookId, $lines, $amount, $maxDisc, $overLimit, $probability, $category, $territoryId, $agentId, $campaignId) {
            $isNew = ! $o->exists;
            $stageChanged = $isNew || (int) $o->stage_id !== $stage->id;
            $o->fill([
                'name' => mb_substr($name, 0, 255), 'contact_id' => $customer->id, 'owner_id' => $ownerId, 'stage_id' => $stage->id, 'territory_id' => $territoryId, 'agent_id' => $agentId,
                ...(\App\Services\Marketing\Marketing::ready() ? ['campaign_id' => $campaignId] : []),
                'type' => array_key_exists($d['type'] ?? '', Opportunity::TYPES) ? $d['type'] : ($o->type ?? 'new'),
                'source_id' => $d['source_id'] ?? $o->source_id, 'price_book_id' => $bookId, 'amount' => $amount, 'close_date' => $d['close_date'],
                'next_step' => isset($d['next_step']) ? (mb_substr(trim((string) $d['next_step']), 0, 255) ?: null) : $o->next_step,
                'description' => $d['description'] ?? $o->description, 'max_discount' => $maxDisc,
                // A stage move resets probability and category to the stage's own; otherwise a typed value wins.
                'probability' => $stageChanged ? ($probability ?? $stage->probability) : ($probability ?? $o->probability),
                'forecast_category' => $stageChanged ? ($category ?? $stage->forecast_category) : ($category ?? $o->forecast_category),
            ]);
            if ($isNew) {
                $o->fill(['status' => 'open', 'created_by' => $by?->id, 'lead_id' => $d['lead_id'] ?? null, 'stage_changed_at' => now()]);
            } elseif ($stageChanged) {
                $o->stage_changed_at = now();
            }
            $o->approval_status = $this->approvalState($o, $overLimit, $maxDisc);
            $from = $isNew ? null : $o->getOriginal('stage_id');
            $o->save();
            if (! $o->number) {
                $o->update(['number' => (AccountingSetting::current()->opportunity_prefix ?: 'OPP-').str_pad((string) $o->id, 5, '0', STR_PAD_LEFT)]);
            }
            if (array_key_exists('lines', $d)) {
                $o->lines()->delete();
                foreach ($lines as $l) {
                    unset($l['limit']);
                    $o->lines()->create($l);
                }
            }
            if ($stageChanged) {
                $this->history($o, $from, $by);
            }
            if ($isNew) {
                $this->activities->log('opportunity', $o->id, 'system', 'Opportunity created: '.Crm::money($o->amount).', closing '.$o->close_date->format('j M Y'), null, $by);
                $this->activities->log('customer', $o->contact_id, 'system', 'New opportunity '.$o->number.': '.$o->name, null, $by);
            } elseif ($stageChanged) {
                $this->activities->log('opportunity', $o->id, 'system', 'Stage: '.$stage->name, null, $by);
            }

            return $o->fresh(['lines', 'stage', 'customer']);
        });
    }

    /** What the discount needs now. A change that goes beyond an approval (or a pending request) needs a new one. */
    private function approvalState(Opportunity $o, bool $overLimit, float $maxDisc): string
    {
        if (! $overLimit) {
            if ($o->approval_status === 'pending') {
                $o->approvals()->where('status', 'pending')->update(['status' => 'withdrawn', 'decision_note' => 'Discount brought back within the limit']);
            }

            return 'none';
        }
        if ($o->approval_status === 'approved' && $o->approved_discount !== null && $maxDisc <= $o->approved_discount + 0.001) {
            return 'approved';
        }
        if ($o->approval_status === 'pending' && $o->approvals()->where('status', 'pending')->where('discount', '>=', $maxDisc - 0.001)->exists()) {
            return 'pending';
        }
        if ($o->exists) {
            $o->approvals()->where('status', 'pending')->update(['status' => 'withdrawn', 'decision_note' => 'Discount changed after the request']);
        }

        return 'needed';
    }

    private function history(Opportunity $o, ?int $from, ?User $by): void
    {
        StageHistory::query()->create(['opportunity_id' => $o->id, 'from_stage_id' => $from, 'to_stage_id' => $o->stage_id, 'amount' => $o->amount,
            'probability' => $o->probability, 'close_date' => $o->close_date, 'user_id' => $by?->id, 'created_at' => now()]);
    }

    /** Drag on the pipeline board, or "Move to stage". */
    public function move(Opportunity $o, int $stageId, ?User $by): Opportunity
    {
        if (! $o->isOpen()) {
            $this->fail('stage_id', 'This opportunity is closed. Reopen it first.');
        }
        if ($by && ! Sales::mayEdit($o, $by)) {
            $this->fail('stage_id', 'Only the owner or a sales manager can move this deal.');
        }
        $stage = Stage::query()->where('is_active', true)->find($stageId) ?? $this->fail('stage_id', 'Unknown stage.');
        if ($stage->is_won) {
            return $this->won($o, $by);
        }
        if ($stage->is_lost) {
            $this->fail('stage_id', 'Use "Lost" so you can give the reason.');
        }
        if ($stage->id === $o->stage_id) {
            return $o;
        }
        $from = $o->stage_id;
        $o->update(['stage_id' => $stage->id, 'probability' => $stage->probability, 'forecast_category' => $stage->forecast_category, 'stage_changed_at' => now()]);
        $this->history($o, $from, $by);
        $this->activities->log('opportunity', $o->id, 'system', 'Stage: '.$stage->name, null, $by);

        return $o->fresh();
    }

    public function won(Opportunity $o, ?User $by, ?string $note = null): Opportunity
    {
        if (! $o->isOpen()) {
            $this->fail('status', 'This opportunity is already closed.');
        }
        if ($by && ! Sales::mayEdit($o, $by)) {
            $this->fail('status', 'Only the owner or a sales manager can close this deal.');
        }
        if (in_array($o->approval_status, ['needed', 'pending', 'rejected'], true)) {
            $this->fail('status', 'The discount is above your limit and has not been approved yet.');
        }
        $stageId = Stage::wonId() ?? $this->fail('status', 'Add a "won" stage in Sales setup → Stages.');

        return DB::transaction(function () use ($o, $by, $note, $stageId) {
            $from = $o->stage_id;
            $o->update(['status' => 'won', 'stage_id' => $stageId, 'probability' => 100, 'forecast_category' => 'closed', 'closed_at' => now(), 'stage_changed_at' => now(), 'lost_reason' => null]);
            $this->history($o, $from, $by);
            $this->activities->log('opportunity', $o->id, 'system', 'WON'.($note ? ': '.$note : ''), null, $by);
            $this->activities->log('customer', $o->contact_id, 'system', 'Won '.$o->number.' ('.Crm::money($o->amount).')', null, $by);
            Contact::query()->whereKey($o->contact_id)->whereIn('crm_status', ['prospect'])->update(['crm_status' => 'active']);
            Contact::query()->whereKey($o->contact_id)->whereNull('crm_status')->update(['crm_status' => 'active']);
            Crm::notify(collect([$o->owner])->merge(Sales::managers())->filter()->reject(fn ($u) => $u->id === $by?->id), 'Deal won: '.$o->number,
                ($o->customer?->name ?? '').' · '.Crm::money($o->amount).($note ? ' · '.$note : ''), OpportunityResource::getUrl('edit', ['record' => $o->id], panel: 'admin'), 'success', 'heroicon-o-trophy');

            return $o->fresh();
        });
    }

    public function lost(Opportunity $o, string $reason, ?User $by): Opportunity
    {
        if (! $o->isOpen()) {
            $this->fail('status', 'This opportunity is already closed.');
        }
        if ($by && ! Sales::mayEdit($o, $by)) {
            $this->fail('status', 'Only the owner or a sales manager can close this deal.');
        }
        if (trim($reason) === '') {
            $this->fail('reason', 'Why was it lost?');
        }
        $stageId = Stage::lostId() ?? $this->fail('status', 'Add a "lost" stage in Sales setup → Stages.');
        $from = $o->stage_id;
        $o->update(['status' => 'lost', 'stage_id' => $stageId, 'probability' => 0, 'forecast_category' => 'omitted', 'closed_at' => now(), 'stage_changed_at' => now(),
            'lost_reason' => mb_substr(trim($reason), 0, 255)]);
        $o->approvals()->where('status', 'pending')->update(['status' => 'withdrawn', 'decision_note' => 'Deal lost']);
        $this->history($o, $from, $by);
        $this->activities->log('opportunity', $o->id, 'system', 'LOST: '.$reason, null, $by);

        return $o->fresh();
    }

    public function reopen(Opportunity $o, ?User $by): Opportunity
    {
        if ($o->isOpen()) {
            return $o;
        }
        if ($by && ! Sales::mayEdit($o, $by)) {
            $this->fail('status', 'Only the owner or a sales manager can reopen this deal.');
        }
        $back = $o->history()->whereNotNull('from_stage_id')->first()?->from_stage_id;
        $stage = Stage::query()->find($back);
        if (! $stage || $stage->isClosed() || ! $stage->is_active) {
            $stage = Stage::query()->find(Stage::firstOpenId());
        }
        $from = $o->stage_id;
        $o->update(['status' => 'open', 'stage_id' => $stage->id, 'probability' => $stage->probability, 'forecast_category' => $stage->forecast_category,
            'closed_at' => null, 'lost_reason' => null, 'stage_changed_at' => now(), 'close_date' => $o->close_date->lt(now()->startOfDay()) ? now()->addDays(30)->toDateString() : $o->close_date]);
        $this->history($o, $from, $by);
        $this->activities->log('opportunity', $o->id, 'system', 'Reopened at '.$stage->name, null, $by);

        return $o->fresh();
    }

    // ------------------------------------------------------------------ approvals

    public function requestApproval(Opportunity $o, ?string $reason, User $by): Approval
    {
        if (! $o->isOpen()) {
            $this->fail('reason', 'This opportunity is closed.');
        }
        if (! Sales::mayEdit($o, $by)) {
            $this->fail('reason', 'Only the owner or a sales manager can ask for approval.');
        }
        if (! in_array($o->approval_status, ['needed', 'rejected'], true)) {
            $this->fail('reason', $o->approval_status === 'pending' ? 'Approval has already been asked for.' : 'No approval is needed for this discount.');
        }
        if (trim((string) $reason) === '') {
            $this->fail('reason', 'Say why the customer needs this discount.');
        }
        $level = $o->max_discount > Sales::managerLimit() + 0.001 ? 'admin' : 'manager';
        $a = DB::transaction(function () use ($o, $reason, $by, $level) {
            $a = Approval::query()->create(['opportunity_id' => $o->id, 'requested_by' => $by->id, 'discount' => $o->max_discount, 'amount' => $o->amount,
                'level' => $level, 'reason' => mb_substr(trim((string) $reason), 0, 500), 'status' => 'pending']);
            $o->update(['approval_status' => 'pending']);
            $this->activities->log('opportunity', $o->id, 'system', 'Discount approval asked: '.rtrim(rtrim(number_format($o->max_discount, 2), '0'), '.').'% ('.Approval::LEVELS[$level].')', $reason, $by);

            return $a;
        });
        $who = ($level === 'admin' ? Sales::admins() : Sales::managers())->reject(fn ($u) => $u->id === $by->id);
        Crm::notify($who->isEmpty() ? Sales::admins() : $who, 'Discount to approve: '.$o->number, $by->name.' asks '.rtrim(rtrim(number_format($o->max_discount, 2), '0'), '.').'% on '
            .($o->customer?->name ?? '').' ('.Crm::money($o->amount).').', ApprovalResource::getUrl('index', panel: 'admin'), 'warning', 'heroicon-o-scale');

        return $a;
    }

    public static function mayDecide(Approval $a, User $u): bool
    {
        if ($a->status !== 'pending') {
            return false;
        }
        if (Sales::can('setup', $u)) {
            return true; // a sales admin may approve anything, even their own request
        }

        return $a->level === 'manager' && Sales::can('manage', $u) && $a->requested_by !== $u->id;
    }

    public function decide(Approval $a, bool $approve, ?string $note, User $by): Approval
    {
        if ($a->status !== 'pending') {
            $this->fail('note', 'This request has already been decided.');
        }
        if (! self::mayDecide($a, $by)) {
            $this->fail('note', $a->level === 'admin' ? 'Only a sales admin can approve a discount this big.' : 'You can\'t approve this request (your own requests go to another manager).');
        }
        if (! $approve && trim((string) $note) === '') {
            $this->fail('note', 'Say why, so the rep can rework the deal.');
        }
        $o = $a->opportunity;
        DB::transaction(function () use ($a, $approve, $note, $by, $o) {
            $a->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note ? mb_substr(trim($note), 0, 500) : null]);
            $o->update($approve ? ['approval_status' => 'approved', 'approved_discount' => $a->discount] : ['approval_status' => 'rejected']);
            $this->activities->log('opportunity', $o->id, 'system', 'Discount '.($approve ? 'approved' : 'rejected').' by '.$by->name, $note, $by);
        });
        Crm::notify($a->requester, 'Discount '.($approve ? 'approved' : 'rejected').': '.$o->number, ($o->customer?->name ?? '').($note ? ' · '.$note : ''),
            OpportunityResource::getUrl('edit', ['record' => $o->id], panel: 'admin'), $approve ? 'success' : 'danger', 'heroicon-o-scale');

        return $a->fresh();
    }

    // ------------------------------------------------------------------ proposals and leads

    /** A draft CRM proposal with the opportunity's products (blocked until any discount above the limit is approved). */
    public function toProposal(Opportunity $o, User $by): Proposal
    {
        if (! $o->isOpen()) {
            $this->fail('lines', 'This opportunity is closed.');
        }
        if (! Sales::mayEdit($o, $by)) {
            $this->fail('lines', 'Only the owner or a sales manager can quote this deal.');
        }
        if (in_array($o->approval_status, ['needed', 'pending', 'rejected'], true)) {
            $this->fail('lines', 'The discount is above your limit: get it approved first.');
        }
        $o->loadMissing(['lines', 'customer']);
        if ($o->lines->isEmpty()) {
            $this->fail('lines', 'Add the products first.');
        }
        $person = $o->customer->primaryPerson();

        return DB::transaction(function () use ($o, $by, $person) {
            $p = app(ProposalService::class)->save(new Proposal, [
                'subject' => $o->name, 'contact_id' => $o->contact_id, 'assigned_to' => $o->owner_id,
                'to_name' => $person?->name, 'to_email' => $person?->email ?: $o->customer->email,
                'terms' => AccountingSetting::current()->proposal_terms,
                'lines' => $o->lines->map(fn ($l) => ['item_id' => $l->item_id, 'description' => $l->description, 'quantity' => $l->quantity, 'unit_price' => $l->list_price,
                    'discount_percent' => $l->discount_percent, 'tax_rate_id' => $l->tax_rate_id, 'account_id' => $l->account_id])->all(),
            ], $by);
            $p->forceFill(['opportunity_id' => $o->id])->save();
            // Quoting moves an early deal to the proposal stage.
            $quoteStage = Stage::ordered()->first(fn (Stage $s) => ! $s->isClosed() && $s->forecast_category === 'best_case');
            if ($quoteStage && ($o->stage?->sort ?? 0) < $quoteStage->sort) {
                $this->move($o, $quoteStage->id, $by);
            }
            $this->activities->log('opportunity', $o->id, 'system', 'Proposal '.$p->number.' drafted', null, $by);

            return $p;
        });
    }

    /** Called when a proposal is accepted (by the customer online, or marked by staff). */
    public function proposalAccepted(Proposal $p): void
    {
        if (! $p->opportunity_id || ! AccountingSetting::current()->sales_win_on_accept) {
            return;
        }
        $o = Opportunity::query()->find($p->opportunity_id);
        if (! $o || ! $o->isOpen()) {
            return;
        }
        // Amount follows the accepted proposal (excl. VAT).
        $o->forceFill(['amount' => (float) $p->subtotal])->save();
        if (in_array($o->approval_status, ['needed', 'pending', 'rejected'], true)) {
            $this->activities->log('opportunity', $o->id, 'system', 'Proposal '.$p->number.' accepted, but the discount is not approved: close the deal after approval', null, null);
            Crm::notify(collect([$o->owner])->filter(), 'Proposal accepted, discount not approved: '.$o->number, 'Get the discount approved, then mark the deal won.',
                OpportunityResource::getUrl('edit', ['record' => $o->id], panel: 'admin'), 'warning');

            return;
        }
        $this->won($o, null, 'Proposal '.$p->number.' accepted');
    }

    /** Lead → customer + opportunity in one step (called after LeadService::convert). */
    public function fromLead(Lead $lead, Contact $c, array $d, ?User $by): Opportunity
    {
        // The lead's owner keeps the deal if they are on the sales team (a rep converting can only own it themselves).
        $assignee = $lead->assigned_to ? User::query()->find($lead->assigned_to) : null;
        $owner = $assignee && Sales::can('view', $assignee) && (! $by || $assignee->id === $by->id || Sales::can('manage', $by)) ? $assignee->id : $by?->id;

        $o = $this->save(new Opportunity, [
            'name' => $d['opportunity_name'] ?? ($c->name.': Prompt Aid'), 'contact_id' => $c->id, 'lead_id' => $lead->id,
            'owner_id' => $owner,
            'amount' => $d['opportunity_amount'] ?? $lead->value ?? 0, 'close_date' => $d['opportunity_close_date'] ?? now()->addDays(30)->toDateString(),
            'source_id' => $lead->source_id, 'type' => 'new', 'stage_id' => $d['opportunity_stage_id'] ?? null,
        ], $by);
        if ($lead->agent_id && ! $o->agent_id) {
            $o->forceFill(['agent_id' => $lead->agent_id])->save(); // an agent's referral stays theirs on the deal
        }
        if (($lead->campaign_id ?? null) && ! $o->campaign_id) {
            $o->forceFill(['campaign_id' => $lead->campaign_id])->save(); // the campaign that found the lead gets the deal (ROI)
        }

        return $o;
    }
}
