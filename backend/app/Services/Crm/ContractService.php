<?php

namespace App\Services\Crm;

use App\Filament\Resources\Crm\Contracts\ContractResource;
use App\Http\Controllers\Accounting\PrintController;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Crm\Contract;
use App\Models\Crm\ContractType;
use App\Models\Crm\Proposal;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Contracts: draft → sent → signed online (ECTA) → countersigned; renewals, reminders before the end date, termination. */
class ContractService
{
    public function __construct(private ActivityService $activities) {}

    public function save(Contract $c, array $d, ?User $by): Contract
    {
        if ($c->exists && ! $c->isEditable()) {
            throw ValidationException::withMessages(['subject' => 'A signed contract can\'t be changed: renew it, or terminate it and start a new one.']);
        }
        if (empty($d['contact_id'])) {
            throw ValidationException::withMessages(['contact_id' => 'Choose the customer.']);
        }
        if (trim((string) ($d['subject'] ?? '')) === '') {
            throw ValidationException::withMessages(['subject' => 'Give the contract a subject.']);
        }
        if (empty($d['start_date'])) {
            throw ValidationException::withMessages(['start_date' => 'Enter the start date.']);
        }
        if (! empty($d['end_date']) && Carbon::parse($d['end_date'])->lt(Carbon::parse($d['start_date']))) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be after the start date.']);
        }
        $type = ! empty($d['type_id']) ? ContractType::query()->find($d['type_id']) : null;
        $content = trim((string) ($d['content'] ?? ''));
        if ($content === '' && $type?->template) {
            $content = $type->template;
        }

        return DB::transaction(function () use ($c, $d, $by, $content) {
            $c->fill([
                'contact_id' => $d['contact_id'], 'type_id' => $d['type_id'] ?? null, 'proposal_id' => $d['proposal_id'] ?? $c->proposal_id,
                'subject' => trim($d['subject']), 'value' => isset($d['value']) && $d['value'] !== '' ? round((float) $d['value'], 2) : null,
                'start_date' => $d['start_date'], 'end_date' => $d['end_date'] ?? null, 'auto_renew' => (bool) ($d['auto_renew'] ?? false),
                'renewal_notice_days' => max(1, min(365, (int) ($d['renewal_notice_days'] ?? 60) ?: 60)),
                'owner_id' => $d['owner_id'] ?? $c->owner_id ?? $by?->id, 'content' => $content,
            ]);
            if (! $c->exists) {
                $c->status = 'draft';
                $c->created_by = $by?->id;
            }
            $c->save();
            if (! $c->number) {
                $c->update(['number' => (AccountingSetting::current()->contract_prefix ?: 'CON-').str_pad((string) $c->id, 5, '0', STR_PAD_LEFT)]);
            }

            return $c->fresh(['customer', 'type']);
        });
    }

    /** Starting a contract from an accepted proposal. */
    public function fromProposal(Proposal $p, ?int $typeId, ?User $by): Contract
    {
        if (! $p->contact_id) {
            throw ValidationException::withMessages(['proposal' => 'Convert the lead to a customer first.']);
        }
        $type = $typeId ? ContractType::query()->find($typeId) : null;
        $start = now()->toDateString();

        return $this->save(new Contract, ['contact_id' => $p->contact_id, 'type_id' => $type?->id, 'proposal_id' => $p->id, 'subject' => $p->subject,
            'value' => $p->total, 'start_date' => $start, 'end_date' => $type?->default_months ? now()->addMonths($type->default_months)->subDay()->toDateString() : null,
            'owner_id' => $p->assigned_to, 'content' => $type?->template], $by);
    }

    /** The contract text with {placeholders} filled in, exactly as the customer sees and signs it. */
    public function render(Contract $c): string
    {
        $c->loadMissing('customer');
        $company = app(PrintController::class)->company()['company_name'] ?: 'Prompt Aid';
        $map = [
            '{company}' => $company, '{customer}' => $c->customer?->name ?? '', '{customer_address}' => (string) ($c->customer?->address ?? ''),
            '{registration}' => $c->customer?->registration_number ? ' (registration number '.$c->customer->registration_number.')' : '',
            '{start_date}' => $c->start_date?->format('j F Y') ?? '', '{end_date}' => $c->end_date?->format('j F Y') ?? 'open-ended (until ended on notice)',
            '{value}' => $c->value !== null ? Crm::money($c->value) : 'as set out in the accepted proposal', '{today}' => now()->format('j F Y'), '{number}' => (string) $c->number,
        ];

        return strtr((string) $c->content, $map);
    }

    public function send(Contract $c, ?string $to, ?string $message, ?User $by): bool
    {
        if (! in_array($c->status, ['draft', 'sent'], true)) {
            throw ValidationException::withMessages(['to' => 'Only unsigned contracts can be sent for signature.']);
        }
        if (trim((string) $c->content) === '') {
            throw ValidationException::withMessages(['to' => 'Add the contract text first.']);
        }
        $emailed = false;
        if ($to && CrmMailer::configured()) {
            app(CrmMailer::class)->sendLink($to, 'Contract '.$c->number.' to sign: '.$c->subject, 'Please read and sign the contract "'.$c->subject.'" online.', 'Read and sign', $c->publicUrl(), $message);
            $emailed = true;
        }
        $c->update(['status' => 'sent', 'sent_at' => now(), 'signer_email' => $to ? Str::lower($to) : $c->signer_email]);
        $this->activities->log('customer', $c->contact_id, 'email', 'Contract '.$c->number.' sent for signature'.($emailed ? ' to '.$to : ' (link shared)'), null, $by);

        return $emailed;
    }

    public function sign(Contract $c, array $d, ?string $ip): Contract
    {
        if ($c->status !== 'sent') {
            throw ValidationException::withMessages(['contract' => $c->status === 'signed' ? 'This contract has already been signed.' : 'This contract is not open for signature.']);
        }
        if (trim((string) ($d['name'] ?? '')) === '') {
            throw ValidationException::withMessages(['name' => 'Type your full name.']);
        }
        if (empty($d['agree'])) {
            throw ValidationException::withMessages(['agree' => 'Confirm that you have read the contract and may sign it.']);
        }
        if (! Crm::validSignature($d['signature'] ?? null)) {
            throw ValidationException::withMessages(['signature' => 'Please sign in the box.']);
        }
        $text = $this->render($c);
        $c->update(['status' => 'signed', 'signed_at' => now(), 'signer_name' => mb_substr(trim($d['name']), 0, 120), 'signer_title' => isset($d['title']) ? mb_substr(trim((string) $d['title']), 0, 120) ?: null : null,
            'signer_email' => isset($d['email']) && filter_var($d['email'], FILTER_VALIDATE_EMAIL) ? Str::lower($d['email']) : $c->signer_email,
            'signature' => $d['signature'], 'signer_ip' => $ip, 'content' => $text, 'content_hash' => hash('sha256', $text)]);
        $this->activities->log('customer', $c->contact_id, 'system', 'Contract '.$c->number.' SIGNED by '.$c->signer_name, null, null);
        Crm::notify(collect([$c->owner])->filter()->whenEmpty(fn () => Crm::staff()), 'Contract signed: '.$c->number, ($c->customer?->name ?? '').' signed "'.$c->subject.'". Countersign it in the CRM.',
            ContractResource::getUrl('edit', ['record' => $c->id], panel: 'admin'), 'success', 'heroicon-o-check-badge');

        return $c;
    }

    public function countersign(Contract $c, User $by): Contract
    {
        if ($c->status !== 'signed' || $c->countersigned_at) {
            throw ValidationException::withMessages(['contract' => $c->countersigned_at ? 'Already countersigned.' : 'The customer must sign first.']);
        }
        $c->update(['countersigned_by' => $by->id, 'countersigned_at' => now()]);
        $this->activities->log('customer', $c->contact_id, 'system', 'Contract '.$c->number.' countersigned by '.$by->name, null, $by);

        return $c;
    }

    public function renew(Contract $c, array $d, ?User $by): Contract
    {
        if ($c->status !== 'signed') {
            throw ValidationException::withMessages(['new_end_date' => 'Only signed contracts can be renewed.']);
        }
        $new = Carbon::parse($d['new_end_date'] ?? '');
        if ($c->end_date && $new->lte($c->end_date)) {
            throw ValidationException::withMessages(['new_end_date' => 'The new end date must be after the current one ('.$c->end_date->format('j M Y').').']);
        }

        return DB::transaction(function () use ($c, $d, $new, $by) {
            $c->renewals()->create(['old_end_date' => $c->end_date?->toDateString(), 'new_end_date' => $new->toDateString(), 'old_value' => $c->value,
                'new_value' => isset($d['new_value']) && $d['new_value'] !== '' ? round((float) $d['new_value'], 2) : $c->value, 'note' => $d['note'] ?? null, 'renewed_by' => $by?->id]);
            $c->update(['end_date' => $new->toDateString(), 'value' => isset($d['new_value']) && $d['new_value'] !== '' ? round((float) $d['new_value'], 2) : $c->value, 'renewal_notified_at' => null]);
            $this->activities->log('customer', $c->contact_id, 'system', 'Contract '.$c->number.' renewed to '.$new->format('j M Y'), $d['note'] ?? null, $by);

            return $c->fresh();
        });
    }

    public function terminate(Contract $c, string $date, string $reason, ?User $by): Contract
    {
        if (! in_array($c->status, ['signed'], true)) {
            throw ValidationException::withMessages(['date' => 'Only signed contracts can be terminated (void a draft instead).']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give the reason.']);
        }
        $c->update(['status' => 'terminated', 'terminated_on' => $date, 'termination_reason' => mb_substr(trim($reason), 0, 255),
            'end_date' => $c->end_date && $c->end_date->lt(Carbon::parse($date)) ? $c->end_date : $date]);
        $this->activities->log('customer', $c->contact_id, 'system', 'Contract '.$c->number.' terminated from '.Carbon::parse($date)->format('j M Y').': '.$reason, null, $by);

        return $c;
    }

    public function void(Contract $c, ?User $by): Contract
    {
        if (! in_array($c->status, ['draft', 'sent'], true)) {
            throw ValidationException::withMessages(['contract' => 'A signed contract is terminated, not voided.']);
        }
        $c->update(['status' => 'void']);
        $this->activities->log('customer', $c->contact_id, 'system', 'Contract '.$c->number.' voided', null, $by);

        return $c;
    }

    /** Tick (daily): remind the owner before a contract ends; auto-renew those set to renew. */
    public function renewalTick(): array
    {
        $notified = 0;
        $renewed = 0;
        $today = now()->startOfDay();
        Contract::query()->where('status', 'signed')->whereNotNull('end_date')->with(['owner', 'customer', 'type'])->get()
            ->each(function (Contract $c) use ($today, &$notified, &$renewed) {
                if ($c->auto_renew && $c->end_date->lt($today)) {
                    $months = $c->type?->default_months ?: 12;
                    $this->renew($c, ['new_end_date' => $c->end_date->copy()->addMonths($months)->toDateString(), 'note' => 'Renewed automatically'], null);
                    Crm::notify(collect([$c->owner])->filter()->whenEmpty(fn () => Crm::staff()), 'Contract renewed automatically: '.$c->number,
                        ($c->customer?->name ?? '').' · now ends '.$c->fresh()->end_date->format('j M Y').'.', ContractResource::getUrl('edit', ['record' => $c->id], panel: 'admin'));
                    $renewed++;

                    return;
                }
                if (! $c->renewal_notified_at && $c->end_date->gte($today) && $c->end_date->lte($today->copy()->addDays($c->renewal_notice_days))) {
                    Crm::notify(collect([$c->owner])->filter()->whenEmpty(fn () => Crm::staff()), 'Contract ending '.$c->end_date->format('j M Y').': '.$c->number,
                        ($c->customer?->name ?? '').' · '.$c->subject.($c->auto_renew ? ' (renews automatically)' : ' · renew or let it end'),
                        ContractResource::getUrl('edit', ['record' => $c->id], panel: 'admin'), 'warning', 'heroicon-o-clock');
                    $c->update(['renewal_notified_at' => now()]);
                    $notified++;
                }
            });

        return ['notified' => $notified, 'renewed' => $renewed];
    }

    /** Customers' contracts summary for the customer page. */
    public static function activeFor(Contact $c): int
    {
        return $c->contracts()->where('status', 'signed')->get()->filter(fn (Contract $x) => in_array($x->state(), ['active', 'expiring', 'not_started'], true))->count();
    }
}
