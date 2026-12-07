<?php

namespace App\Services\Marketing;

use App\Models\Accounting\Bill;
use App\Models\Marketing\Campaign;
use App\Models\Marketing\Message;
use App\Models\Marketing\Segment;
use App\Models\Marketing\Suppression;
use App\Models\NewsletterSubscriber;
use App\Models\Sales\Opportunity;
use App\Models\User;
use App\Services\Crm\Crm;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Email campaigns: draft → scheduled → sending (in batches, under the hourly limit) → sent; plus non-email campaigns
 * (events, ads) that only track cost, leads and won deals for ROI.
 */
class CampaignService
{
    public function __construct(private SegmentService $segments, private MarketingMailer $mailer) {}

    public function save(Campaign $c, array $d, ?User $by): Campaign
    {
        if (! Marketing::can('manage', $by)) {
            throw ValidationException::withMessages(['name' => 'You may not change campaigns.']);
        }
        if ($c->exists && ! $c->editable()) {
            // A sent campaign: only its cost, bill and notes can still change (for ROI).
            $c->fill(array_intersect_key($this->costFields($d, $c), array_flip(['cost', 'bill_id'])) + ['notes' => array_key_exists('notes', $d) ? $d['notes'] : $c->notes])->save();

            return $c;
        }
        $name = trim((string) ($d['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Give the campaign a name.']);
        }
        $kind = array_key_exists($d['kind'] ?? '', Campaign::KINDS) ? $d['kind'] : ($c->kind ?: 'email');
        $segmentId = ! empty($d['segment_id']) ? (int) $d['segment_id'] : null;
        if ($segmentId && ! Segment::query()->whereKey($segmentId)->exists()) {
            throw ValidationException::withMessages(['segment_id' => 'Choose a segment.']);
        }
        $c->fill([
            'name' => mb_substr($name, 0, 120), 'kind' => $kind,
            'segment_id' => $kind === 'email' ? $segmentId : null,
            'subject' => $kind === 'email' ? (mb_substr(trim((string) ($d['subject'] ?? '')), 0, 190) ?: null) : null,
            'preheader' => $kind === 'email' ? (mb_substr(trim((string) ($d['preheader'] ?? '')), 0, 190) ?: null) : null,
            'body' => $kind === 'email' ? (MarketingMailer::clean($d['body'] ?? '') ?: null) : null,
            'notes' => $d['notes'] ?? $c->notes,
        ] + $this->costFields($d, $c));
        if ($kind !== 'email') {
            $c->status = $c->status === 'cancelled' ? 'cancelled' : 'sent'; // nothing to send: it is "running" once saved
            $c->started_at ??= isset($d['started_at']) && $d['started_at'] ? Carbon::parse($d['started_at']) : now();
            $c->sent_at ??= $c->started_at;
        }
        if (! $c->exists) {
            $c->created_by = $by?->id;
            $c->status ??= 'draft';
        }
        $c->save();

        return $c;
    }

    private function costFields(array $d, Campaign $c): array
    {
        $billId = array_key_exists('bill_id', $d) ? ($d['bill_id'] ? (int) $d['bill_id'] : null) : $c->bill_id;
        if ($billId && ! Bill::query()->whereKey($billId)->whereNotIn('status', ['draft', 'void'])->exists()) {
            throw ValidationException::withMessages(['bill_id' => 'Choose an approved supplier bill.']);
        }
        $cost = array_key_exists('cost', $d) ? round(max(0, (float) $d['cost']), 2) : (float) $c->cost;

        return ['bill_id' => $billId, 'cost' => $cost];
    }

    /** What the campaign cost (excl. VAT): the linked bill, or the amount typed in. */
    public static function costOf(Campaign $c): float
    {
        if ($c->bill_id && ($b = $c->bill) && ! in_array($b->status, ['draft', 'void'], true)) {
            return round((float) $b->subtotal, 2);
        }

        return round((float) $c->cost, 2);
    }

    private function assertSendable(Campaign $c): void
    {
        if (! $c->isEmail()) {
            throw ValidationException::withMessages(['kind' => 'Only email campaigns are sent.']);
        }
        if (! MarketingMailer::configured()) {
            throw ValidationException::withMessages(['subject' => 'Email sending is not set up on this server yet (mail settings).']);
        }
        if (! $c->subject || ! trim(strip_tags((string) $c->body))) {
            throw ValidationException::withMessages(['subject' => 'Add a subject and the email text first.']);
        }
    }

    public function sendTest(Campaign $c, string $email, ?User $by): void
    {
        $this->assertSendable($c);
        $email = trim($email);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Enter a valid email address.']);
        }
        $to = ['email' => $email, 'name' => $by?->name, 'first_name' => $by ? strtok((string) $by->name, ' ') : null, 'company' => 'Sample Medical Practice'];
        $html = $this->mailer->render($c->body, $to, null, $c->code, 'This is a test of a Prompt Aid campaign.', $c->preheader);
        $this->mailer->send($email, '[Test] '.MarketingMailer::merge($c->subject, $to, false), $html, null);
    }

    /** Send now, or at a set time. The list is built when sending starts, so later unsubscribes are respected. */
    public function schedule(Campaign $c, ?Carbon $at, ?User $by): Campaign
    {
        if (! Marketing::can('manage', $by)) {
            throw ValidationException::withMessages(['name' => 'You may not send campaigns.']);
        }
        if ($c->status !== 'draft' && $c->status !== 'scheduled') {
            throw ValidationException::withMessages(['name' => 'This campaign has already gone out.']);
        }
        $this->assertSendable($c);
        if (! $c->segment) {
            throw ValidationException::withMessages(['segment_id' => 'Choose who it goes to (a segment).']);
        }
        if ($this->segments->count($c->segment->rules ?? []) === 0) {
            throw ValidationException::withMessages(['segment_id' => 'Nobody in "'.$c->segment->name.'" can be emailed right now.']);
        }
        $at = $at && $at->isFuture() ? $at : now();
        $c->forceFill(['status' => 'scheduled', 'scheduled_at' => $at, 'sent_by' => $by?->id])->save();
        if ($at->lte(now())) {
            $this->start($c);
            $this->process(); // first batch right away
        }

        return $c->fresh();
    }

    /** Back to draft before it starts. */
    public function unschedule(Campaign $c): Campaign
    {
        if ($c->status !== 'scheduled') {
            throw ValidationException::withMessages(['name' => 'Only a scheduled campaign can go back to draft.']);
        }
        $c->forceFill(['status' => 'draft', 'scheduled_at' => null])->save();

        return $c;
    }

    public function cancel(Campaign $c, ?User $by): Campaign
    {
        if (! in_array($c->status, ['scheduled', 'sending'], true)) {
            throw ValidationException::withMessages(['name' => 'Only a scheduled or sending campaign can be stopped.']);
        }
        DB::transaction(function () use ($c) {
            Message::query()->where('campaign_id', $c->id)->where('status', 'queued')->update(['status' => 'skipped', 'error' => 'Campaign stopped', 'updated_at' => now()]);
            $c->forceFill(['status' => Message::query()->where('campaign_id', $c->id)->where('status', 'sent')->exists() ? 'sent' : 'cancelled', 'sent_at' => $c->sent_at ?? now()])->save();
        });

        return $c->fresh();
    }

    public function duplicate(Campaign $c, ?User $by): Campaign
    {
        $copy = $c->replicate(['code', 'status', 'scheduled_at', 'started_at', 'sent_at', 'sent_by', 'bill_id', 'cost', 'created_by']);
        $copy->forceFill(['name' => mb_substr('Copy of '.$c->name, 0, 120), 'status' => $c->isEmail() ? 'draft' : 'sent', 'cost' => 0, 'created_by' => $by?->id,
            'started_at' => $c->isEmail() ? null : now(), 'sent_at' => $c->isEmail() ? null : now()]);
        $copy->save();

        return $copy;
    }

    /** Build the recipient list (one queued message per person). */
    public function start(Campaign $c): int
    {
        return DB::transaction(function () use ($c) {
            $c = Campaign::query()->lockForUpdate()->find($c->id);
            if ($c->status !== 'scheduled') {
                return 0;
            }
            $rows = $this->segments->recipients($c->segment?->rules ?? []);
            $now = now();
            foreach ($rows->chunk(300) as $chunk) {
                Message::query()->insertOrIgnore($chunk->map(fn ($r) => [
                    'token' => MarketingMailer::newToken(), 'campaign_id' => $c->id, 'email' => $r['email'], 'name' => mb_substr((string) ($r['name'] ?? ''), 0, 190) ?: null,
                    'recipient_type' => $r['type'], 'recipient_id' => $r['id'], 'lead_id' => $r['lead_id'], 'contact_id' => $r['contact_id'],
                    'status' => 'queued', 'created_at' => $now, 'updated_at' => $now,
                ])->values()->all());
            }
            $c->forceFill(['status' => 'sending', 'started_at' => $now])->save();

            return $rows->count();
        });
    }

    /** Emails still allowed this hour (campaigns and sequences share the limit). */
    public static function allowance(): int
    {
        $sent = Message::query()->where('status', 'sent')->where('sent_at', '>=', now()->subHour())->count();

        return max(0, Marketing::hourlyLimit() - $sent);
    }

    /** Background work: start due campaigns, send the next batch, finish campaigns with nothing left. */
    public function process(int $batch = 60): array
    {
        $lock = Cache::lock('marketing.send', 300);
        if (! $lock->get()) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        }
        try {
            foreach (Campaign::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->get() as $c) {
                $this->start($c);
            }
            $out = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
            $room = min($batch, self::allowance());
            if ($room > 0 && MarketingMailer::configured()) {
                $msgs = Message::query()->with('campaign')->where('status', 'queued')->whereNotNull('campaign_id')
                    ->whereHas('campaign', fn ($q) => $q->where('status', 'sending'))->orderBy('id')->limit($room)->get();
                foreach ($msgs as $m) {
                    $out[$this->deliver($m)]++;
                }
            }
            foreach (Campaign::query()->where('status', 'sending')->get() as $c) {
                if (! Message::query()->where('campaign_id', $c->id)->where('status', 'queued')->exists()) {
                    $c->forceFill(['status' => 'sent', 'sent_at' => now()])->save();
                    if ($c->sent_by && ($u = User::query()->find($c->sent_by))) {
                        $n = Message::query()->where('campaign_id', $c->id)->where('status', 'sent')->count();
                        Crm::notify($u, 'Campaign sent: '.$c->name, $n.' email(s) delivered to the mail server.', \App\Filament\Resources\Marketing\Campaigns\CampaignResource::getUrl('index', panel: 'admin'), 'success', 'heroicon-o-megaphone');
                    }
                }
            }

            return $out;
        } finally {
            $lock->release();
        }
    }

    /** Send one queued campaign email: sent | failed | skipped. */
    public function deliver(Message $m): string
    {
        $c = $m->campaign;
        if (Suppression::has($m->email) || NewsletterSubscriber::query()->where('email', $m->email)->whereNotNull('unsubscribed_at')->exists()) {
            $m->update(['status' => 'skipped', 'error' => 'Unsubscribed']);

            return 'skipped';
        }
        $to = ['email' => $m->email, 'name' => $m->name, 'first_name' => $m->name ? strtok($m->name, ' ') : null, 'company' => $this->companyFor($m)];
        try {
            $html = $this->mailer->render($c->body, $to, $m, $c->code, MarketingMailer::why($m->recipient_type), $c->preheader);
            $this->mailer->send($m->email, MarketingMailer::merge($c->subject, $to, false), $html, route('mkt.unsubscribe', $m->token));
            $m->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);

            return 'sent';
        } catch (\Throwable $e) {
            report($e);
            $m->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);

            return 'failed';
        }
    }

    private function companyFor(Message $m): ?string
    {
        if ($m->lead_id && ($l = \App\Models\Crm\Lead::query()->find($m->lead_id))) {
            return $l->company;
        }

        return $m->contact_id ? \App\Models\Accounting\Contact::query()->whereKey($m->contact_id)->value('name') : null;
    }

    /**
     * Results and ROI. Sourced = leads and deals tagged with the campaign (from its forms, links or set by staff).
     * Influenced = other deals won after the campaign started, for people who clicked a link in it.
     */
    public static function stats(Campaign $c): array
    {
        $m = Message::query()->where('campaign_id', $c->id);
        $sent = (clone $m)->where('status', 'sent')->count();
        $opened = (clone $m)->whereNotNull('opened_at')->count();
        $clicked = (clone $m)->whereNotNull('clicked_at')->count();
        $won = Opportunity::query()->where('campaign_id', $c->id)->where('status', 'won');
        $wonAmount = round((float) (clone $won)->sum('amount'), 2);
        $influenced = collect();
        if ($c->started_at && $clicked) {
            $clickers = (clone $m)->whereNotNull('clicked_at')->get(['lead_id', 'contact_id']);
            $influenced = Opportunity::query()->where('status', 'won')->where('closed_at', '>=', $c->started_at)
                ->where(fn ($q) => $q->whereNull('campaign_id')->orWhere('campaign_id', '!=', $c->id))
                ->where(fn ($q) => $q->whereIn('lead_id', $clickers->pluck('lead_id')->filter()->all() ?: [0])->orWhereIn('contact_id', $clickers->pluck('contact_id')->filter()->all() ?: [0]))
                ->get(['id', 'amount']);
        }
        $cost = self::costOf($c);

        return [
            'recipients' => (clone $m)->count(), 'queued' => (clone $m)->where('status', 'queued')->count(), 'sent' => $sent,
            'failed' => (clone $m)->where('status', 'failed')->count(), 'skipped' => (clone $m)->where('status', 'skipped')->count(),
            'opened' => $opened, 'clicked' => $clicked, 'unsubscribed' => (clone $m)->whereNotNull('unsubscribed_at')->count(),
            'open_rate' => $sent ? round($opened / $sent * 100, 1) : null, 'click_rate' => $sent ? round($clicked / $sent * 100, 1) : null,
            'leads' => \App\Models\Crm\Lead::query()->where('campaign_id', $c->id)->count(),
            'deals' => Opportunity::query()->where('campaign_id', $c->id)->count(),
            'won' => (clone $won)->count(), 'won_amount' => $wonAmount,
            'influenced' => $influenced->count(), 'influenced_amount' => round((float) $influenced->sum('amount'), 2),
            'cost' => $cost, 'roi' => $cost > 0 ? round(($wonAmount - $cost) / $cost * 100, 1) : null,
        ];
    }

    /** Most-clicked links. */
    public static function topLinks(Campaign $c, int $limit = 8): array
    {
        return \App\Models\Marketing\Click::query()->join('mkt_messages as mm', 'mm.id', '=', 'mkt_clicks.message_id')->where('mm.campaign_id', $c->id)
            ->selectRaw('mkt_clicks.url, COUNT(*) as n, COUNT(DISTINCT mkt_clicks.message_id) as people')->groupBy('mkt_clicks.url')->orderByDesc('n')->limit($limit)->get()
            ->map(fn ($r) => ['url' => preg_replace('/[?&]utm_[a-z]+=[^&#]*/', '', $r->url), 'clicks' => (int) $r->n, 'people' => (int) $r->people])->all();
    }
}
