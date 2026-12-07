<?php

namespace App\Services\Crm;

use App\Filament\Resources\Crm\Credentials\CredentialResource;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Crm\Credential;
use App\Models\Crm\Person;
use App\Models\User;
use App\Services\Notifications\InAppNotifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The credentialing centre: registrations, licences and cover that a customer must keep valid
 * (HPCSA, SAPC, BHF, indemnity…), uploads from the business portal, staff review, and expiry warnings.
 */
class CredentialService
{
    public const FILE_MIMES = 'pdf,jpg,jpeg,png';

    public const FILE_MAX_KB = 10240;

    public function __construct(private ActivityService $activities) {}

    /**
     * Staff add or change a credential. Maker-checker: what one person adds (or a change to the number, dates, holder
     * or file of a checked one) waits until a different person checks it.
     */
    public function save(Credential $c, array $d, ?User $by, ?UploadedFile $file = null): Credential
    {
        $this->check($d);
        $isNew = ! $c->exists;

        $rechecked = false;
        $saved = DB::transaction(function () use ($c, $d, $by, $file, $isNew, &$rechecked) {
            $before = $c->expires_on?->toDateString();
            $c->fill([
                'contact_id' => $isNew ? (int) $d['contact_id'] : $c->contact_id,
                'type' => $d['type'], 'holder' => $this->clean($d['holder'] ?? null), 'number' => $this->clean($d['number'] ?? null),
                'issuer' => $this->clean($d['issuer'] ?? null), 'issued_on' => $d['issued_on'] ?? null, 'expires_on' => $d['expires_on'] ?? null,
                'notes' => $d['notes'] ?? null,
            ]);
            if ($isNew) {
                $c->fill(['status' => 'pending', 'source' => 'staff', 'uploaded_by' => $by?->id, 'reviewed_by' => null, 'reviewed_at' => null]);
            }
            if ($file) {
                $old = $c->file_path;
                $c->fill(['file_path' => $this->store($file, $c->contact_id), 'original_name' => mb_substr($file->getClientOriginalName(), 0, 250)]);
                if ($old) {
                    Storage::disk(Credential::FILE_DISK)->delete($old);
                }
            } elseif (! empty($d['file_path']) && $d['file_path'] !== $c->file_path) {
                // Filament upload (already stored on the private disk).
                $c->fill(['file_path' => $d['file_path'], 'original_name' => $d['original_name'] ?? basename($d['file_path'])]);
            }
            if ($before !== ($c->expires_on?->toDateString())) {
                $c->notified_days = null; // a new expiry date gets fresh warnings
            }
            if (! $isNew && $c->status === 'verified' && $c->isDirty(['type', 'holder', 'number', 'issuer', 'issued_on', 'expires_on', 'file_path'])) {
                $c->fill(['status' => 'pending', 'uploaded_by' => $by?->id, 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null]);
                $c->source = $c->source ?: 'staff';
                $rechecked = true;
            }
            $c->save();
            if ($c->status === 'verified') {
                $this->supersede($c);
            }
            if ($isNew) {
                $this->activities->log('customer', $c->contact_id, 'system', 'Credential added: '.$c->shortLabel().($c->expires_on ? ' (expires '.$c->expires_on->format('j M Y').')' : ''), null, $by);
            }

            return $c;
        });
        if ($saved->status === 'pending' && ($isNew || $rechecked)) {
            $who = $this->staffFor($saved->customer)->reject(fn (User $u) => $u->id === $by?->id);
            $who = $who->isNotEmpty() ? $who : Crm::staff()->reject(fn (User $u) => $u->id === $by?->id);
            if ($who->isNotEmpty()) {
                Crm::notify($who, 'Document to check: '.$saved->shortLabel(), ($by?->name ?? 'Someone').' '.($isNew ? 'added' : 'changed').' it for '.($saved->customer?->name ?? 'a customer').'. A second person must check it.',
                    CredentialResource::getUrl('index', ['filters' => ['status' => ['value' => 'pending']]], panel: 'admin'), 'info', 'heroicon-o-identification');
            }
        }

        return $saved;
    }

    /** Maker-checker: whoever added or changed a document cannot be the one who accepts it. */
    public static function canVerify(Credential $c, ?User $u): bool
    {
        return $u && $c->status === 'pending' && Crm::can('manage', $u) && $c->uploaded_by !== $u->id;
    }

    /** A person at the customer uploads a new or renewed document from the portal: staff check it before it counts. */
    public function submit(Contact $customer, User $by, array $d, UploadedFile $file): Credential
    {
        $this->check($d);
        $c = DB::transaction(function () use ($customer, $by, $d, $file) {
            return Credential::query()->create([
                'contact_id' => $customer->id, 'type' => $d['type'], 'holder' => $this->clean($d['holder'] ?? null), 'number' => $this->clean($d['number'] ?? null),
                'issuer' => $this->clean($d['issuer'] ?? null), 'issued_on' => $d['issued_on'] ?? null, 'expires_on' => $d['expires_on'] ?? null,
                'file_path' => $this->store($file, $customer->id), 'original_name' => mb_substr($file->getClientOriginalName(), 0, 250),
                'status' => 'pending', 'source' => 'portal', 'uploaded_by' => $by->id,
            ]);
        });
        $this->activities->log('customer', $customer->id, 'system', $by->name.' uploaded '.$c->shortLabel().' in the business portal', null, null);
        Crm::notify($this->staffFor($customer), 'Document to check: '.$c->shortLabel(), $customer->name.' uploaded it in the business portal.',
            CredentialResource::getUrl('index', ['filters' => ['status' => ['value' => 'pending']]], panel: 'admin'), 'info', 'heroicon-o-identification');

        return $c;
    }

    public function verify(Credential $c, User $by, ?string $note = null): Credential
    {
        if ($c->status === 'verified') {
            return $c;
        }
        if ($c->uploaded_by && $c->uploaded_by === $by->id) {
            throw ValidationException::withMessages(['note' => 'You added or changed this document, so someone else must check it.']);
        }
        DB::transaction(function () use ($c, $by, $note) {
            $c->update(['status' => 'verified', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $note ? mb_substr($note, 0, 255) : null, 'notified_days' => null]);
            $this->supersede($c);
        });
        $this->activities->log('customer', $c->contact_id, 'system', 'Credential checked and accepted: '.$c->shortLabel(), $note, $by);
        $this->tellUploader($c, 'Document accepted: '.$c->shortLabel(), 'Thank you, it is on file'.($c->expires_on ? ' until '.$c->expires_on->format('j M Y') : '').'.');

        return $c;
    }

    public function reject(Credential $c, User $by, string $reason): Credential
    {
        if ($c->status !== 'pending') {
            throw ValidationException::withMessages(['reason' => 'Only a document waiting for review can be rejected.']);
        }
        $c->update(['status' => 'rejected', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => mb_substr(trim($reason), 0, 255)]);
        $this->activities->log('customer', $c->contact_id, 'system', 'Credential rejected: '.$c->shortLabel(), $reason, $by);
        $this->tellUploader($c, 'Document not accepted: '.$c->shortLabel(), 'Reason: '.$reason.' Please upload it again in the business portal.');

        return $c;
    }

    public function delete(Credential $c, ?User $by): void
    {
        $label = $c->shortLabel();
        $contact = $c->contact_id;
        if ($c->file_path) {
            Storage::disk(Credential::FILE_DISK)->delete($c->file_path);
        }
        $c->delete();
        $this->activities->log('customer', $contact, 'system', 'Credential removed: '.$label, null, $by);
    }

    /**
     * What a customer must hold (from its segment) and how it stands.
     *
     * @return array{required: int, ok: int, score: ?int, items: array, expired: int, expiring: int, pending: int, missing: int}
     */
    public function compliance(Contact $c): array
    {
        $current = $c->credentials()->current()->get();
        $items = [];
        foreach (Credential::requiredFor($c->segment) as $type) {
            $ofType = $current->where('type', $type);
            $best = $ofType->where('status', 'verified')->sortByDesc(fn (Credential $x) => $x->expires_on?->timestamp ?? PHP_INT_MAX)->first();
            $state = $best ? $best->state() : ($ofType->firstWhere('status', 'pending') ? 'pending' : 'missing');
            $items[$type] = ['label' => Credential::TYPES[$type], 'short' => Credential::SHORT[$type], 'state' => $state, 'credential' => $best];
        }
        $ok = collect($items)->filter(fn ($i) => in_array($i['state'], ['valid', 'no_expiry', 'expiring'], true))->count();
        $verified = $current->where('status', 'verified');

        return [
            'required' => count($items), 'ok' => $ok, 'score' => $items ? (int) round(100 * $ok / count($items)) : null, 'items' => $items,
            'missing' => collect($items)->where('state', 'missing')->count(),
            'expired' => $verified->filter(fn (Credential $x) => $x->state() === 'expired')->count(),
            'expiring' => $verified->filter(fn (Credential $x) => $x->state() === 'expiring')->count(),
            'pending' => $current->where('status', 'pending')->count(),
        ];
    }

    /**
     * Daily: warns staff (and the customer, if Settings say so) as a credential nears its expiry date: once at each
     * notice threshold (e.g. 60, 30 and 7 days) and once when it has expired.
     */
    public function noticeTick(): int
    {
        $days = Credential::noticeDays();
        $tellCustomer = (bool) AccountingSetting::current()->credential_notify_customer;
        $sent = 0;
        Credential::query()->current()->where('status', 'verified')->whereNotNull('expires_on')
            ->where('expires_on', '<=', now()->addDays($days[0])->toDateString())
            ->whereHas('customer', fn ($q) => $q->where('is_active', true))
            ->with('customer.owner')->orderBy('id')->get()
            ->each(function (Credential $c) use ($days, $tellCustomer, &$sent) {
                $left = $c->daysLeft();
                $step = $left < 0 ? 0 : collect($days)->filter(fn ($d) => $d >= $left)->min();
                if ($step === null || ($c->notified_days !== null && $c->notified_days <= $step)) {
                    return;
                }
                $c->forceFill(['notified_days' => $step])->save();
                $when = $left < 0 ? 'expired on '.$c->expires_on->format('j M Y') : 'expires on '.$c->expires_on->format('j M Y').' ('.$left.' '.($left === 1 ? 'day' : 'days').')';
                Crm::notify($this->staffFor($c->customer), $c->customer->name.': '.$c->shortLabel().' '.($left < 0 ? 'has expired' : 'expires soon'),
                    ucfirst($when).'. Ask them for the renewed document.', CredentialResource::getUrl('index', ['search' => $c->customer->name, 'filters' => ['status' => ['value' => 'current']]], panel: 'admin'),
                    $left < 0 ? 'danger' : 'warning', 'heroicon-o-identification');
                // Customers hear about it at each step, but not about something that ran out long ago.
                if ($tellCustomer && $left >= -30) {
                    $this->tellCustomer($c, $when);
                }
                $sent++;
            });

        return $sent;
    }

    /** Customer + required-credential overview for the credentialing page and reports. */
    public function board(): Collection
    {
        return Contact::query()->whereIn('type', ['customer', 'both'])->where('is_active', true)
            ->where(fn ($q) => $q->whereHas('credentials')->orWhereIn('segment', collect(Credential::DEFAULT_RULES)->keys()))
            ->orderBy('name')->get()
            ->map(fn (Contact $c) => ['customer' => $c] + $this->compliance($c))
            ->filter(fn ($r) => $r['required'] > 0 || $r['expired'] + $r['expiring'] + $r['pending'] > 0)->values();
    }

    private function check(array $d): void
    {
        if (! array_key_exists($d['type'] ?? '', Credential::TYPES)) {
            throw ValidationException::withMessages(['type' => 'Choose what kind of document this is.']);
        }
        if (! empty($d['issued_on']) && ! empty($d['expires_on']) && $d['expires_on'] < $d['issued_on']) {
            throw ValidationException::withMessages(['expires_on' => 'The expiry date is before the issue date.']);
        }
    }

    private function clean(?string $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, 250);
    }

    private function store(UploadedFile $file, int $contactId): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'pdf');
        if (! in_array($ext, explode(',', self::FILE_MIMES), true)) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF, JPG or PNG.']);
        }

        return $file->storeAs('crm-credentials/'.$contactId, Str::uuid().'.'.$ext, Credential::FILE_DISK);
    }

    /** A newer checked document replaces older ones of the same kind for the same holder. */
    private function supersede(Credential $c): void
    {
        Credential::query()->current()->where('contact_id', $c->contact_id)->where('type', $c->type)->whereKeyNot($c->id)
            ->whereIn('status', ['verified', 'rejected'])
            ->where(fn ($q) => $c->holder === null ? $q->whereNull('holder') : $q->whereRaw('LOWER(holder) = ?', [Str::lower($c->holder)]))
            ->update(['superseded_at' => now()]);
    }

    private function staffFor(?Contact $c): Collection
    {
        return collect([$c?->owner])->filter(fn ($u) => $u && Crm::can('view', $u))->whenEmpty(fn () => Crm::staff());
    }

    private function tellUploader(Credential $c, string $title, string $body): void
    {
        if ($c->source === 'portal' && $c->uploaded_by) {
            app(InAppNotifier::class)->send($c->uploaded_by, 'account', $title, $body, ['url' => route('account.business.credentials', ['c' => $c->contact_id], false)]);
        }
    }

    /** Emails the customer's main / contract / portal people, and pings portal users in the app. */
    private function tellCustomer(Credential $c, string $when): void
    {
        $people = Person::query()->where('contact_id', $c->contact_id)->where('is_active', true)
            ->where(fn ($q) => $q->where('is_primary', true)->orWhere('gets_contracts', true)->orWhere('portal_enabled', true))->get();
        $portal = PortalService::enabled();
        $url = $portal ? route('account.business.credentials', ['c' => $c->contact_id]) : url('/contact');
        $title = $c->typeLabel().($c->holder ? ' for '.$c->holder : '').' '.$when;
        if (CrmMailer::configured()) {
            foreach ($people->pluck('email')->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->map(fn ($e) => Str::lower($e))->unique() as $email) {
                try {
                    app(CrmMailer::class)->sendLink($email, 'Reminder: '.$title, 'Our records show that '.$c->customer->name.'\'s '.lcfirst($title).'. '
                        .($portal ? 'Please upload the renewed document in your business portal so we can keep working together without interruption.' : 'Please send us the renewed document.'),
                        $portal ? 'Upload the renewed document' : 'Contact us', $url);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
        if ($portal) {
            $people->where('portal_enabled', true)->pluck('user_id')->filter()->unique()
                ->each(fn ($uid) => app(InAppNotifier::class)->send($uid, 'account', 'Reminder: '.$title, 'Upload the renewed document in your business portal.', ['url' => route('account.business.credentials', ['c' => $c->contact_id], false)]));
        }
    }
}
