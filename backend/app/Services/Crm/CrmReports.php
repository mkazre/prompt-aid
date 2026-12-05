<?php

namespace App\Services\Crm;

use App\Models\Accounting\Contact;
use App\Models\Accounting\Invoice;
use App\Models\Crm\Contract;
use App\Models\Crm\Credential;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadSource;
use App\Models\Crm\Project;
use App\Models\Crm\Proposal;
use App\Models\Crm\TimeEntry;
use App\Models\SupportTicket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

/**
 * CRM reports for a period. Every report has the same shape so one screen and one CSV export serve them all:
 * ['summary' => [[label, value, note?]], 'tables' => [['title', 'columns' => [key => [label, 'num'|'text']], 'rows' => [[key => value]]]]].
 */
class CrmReports
{
    public const REPORTS = [
        'sales' => 'Sales & proposals',
        'revenue' => 'Revenue by customer',
        'work' => 'Projects & time',
        'support' => 'Business support',
        'credentials' => 'Credential compliance',
    ];

    public function run(string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $from = $from->startOfDay();
        $to = $to->endOfDay();

        return match ($report) {
            'revenue' => $this->revenue($from, $to),
            'work' => $this->work($from, $to),
            'support' => $this->support($from, $to),
            'credentials' => $this->credentials(),
            default => $this->sales($from, $to),
        };
    }

    private static function pct(int|float $a, int|float $b): ?int
    {
        return $b > 0 ? (int) round(100 * $a / $b) : null;
    }

    public function sales(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $leads = Lead::query()->where('is_junk', false)->whereBetween('created_at', [$from, $to])->get(['id', 'source_id', 'assigned_to', 'is_lost', 'contact_id', 'converted_at', 'value']);
        $converted = Lead::query()->whereBetween('converted_at', [$from, $to])->count();
        $sent = Proposal::query()->whereBetween('sent_at', [$from, $to])->count();
        $decided = Proposal::query()->whereIn('status', ['accepted', 'declined'])->whereBetween('decided_at', [$from, $to])->get(['id', 'status', 'subtotal', 'sent_at', 'decided_at', 'assigned_to']);
        $won = $decided->where('status', 'accepted');
        $days = $decided->filter(fn ($p) => $p->sent_at && $p->decided_at)->map(fn ($p) => $p->sent_at->diffInHours($p->decided_at) / 24);

        $sources = LeadSource::query()->pluck('name', 'id');
        $bySource = $leads->groupBy(fn ($l) => $l->source_id ?? 0)->map(function ($g, $sid) use ($sources) {
            $conv = $g->whereNotNull('contact_id')->count();

            return ['source' => $sources[$sid] ?? 'Unknown', 'leads' => $g->count(), 'converted' => $conv, 'lost' => $g->where('is_lost', true)->count(), 'rate' => self::pct($conv, $g->count())];
        })->sortByDesc('leads')->values()->all();

        $users = User::query()->whereIn('id', $decided->pluck('assigned_to')->merge(Proposal::query()->whereBetween('sent_at', [$from, $to])->pluck('assigned_to'))->filter()->unique())->pluck('name', 'id');
        $sentBy = Proposal::query()->whereBetween('sent_at', [$from, $to])->get(['assigned_to'])->groupBy(fn ($p) => $p->assigned_to ?? 0)->map->count();
        $byOwner = $sentBy->keys()->merge($decided->pluck('assigned_to')->map(fn ($v) => $v ?? 0))->unique()->map(function ($uid) use ($sentBy, $decided, $users) {
            $mine = $decided->filter(fn ($p) => (int) ($p->assigned_to ?? 0) === (int) $uid);
            $w = $mine->where('status', 'accepted');

            return ['owner' => $users[$uid] ?? 'Unassigned', 'sent' => $sentBy[$uid] ?? 0, 'accepted' => $w->count(), 'declined' => $mine->where('status', 'declined')->count(),
                'win' => self::pct($w->count(), $mine->count()), 'value' => round((float) $w->sum('subtotal'), 2)];
        })->sortByDesc('value')->values()->all();

        return [
            'summary' => [
                ['New leads', $leads->count()],
                ['Converted to customers', $converted],
                ['Lead conversion', self::pct($leads->whereNotNull('contact_id')->count(), $leads->count()) === null ? '—' : self::pct($leads->whereNotNull('contact_id')->count(), $leads->count()).'%', 'of leads created in the period'],
                ['Proposals sent', $sent],
                ['Win rate', ($r = self::pct($won->count(), $decided->count())) === null ? '—' : $r.'%', $won->count().' accepted, '.$decided->where('status', 'declined')->count().' declined'],
                ['Accepted value (excl. VAT)', Crm::money($won->sum('subtotal'))],
                ['Average days to a decision', $days->isEmpty() ? '—' : number_format($days->avg(), 1)],
            ],
            'tables' => [
                ['title' => 'Leads by source', 'columns' => ['source' => ['Source', 'text'], 'leads' => ['Leads', 'num'], 'converted' => ['Became customers', 'num'], 'lost' => ['Lost', 'num'], 'rate' => ['Conversion %', 'pct']], 'rows' => $bySource],
                ['title' => 'Proposals by owner', 'columns' => ['owner' => ['Owner', 'text'], 'sent' => ['Sent', 'num'], 'accepted' => ['Accepted', 'num'], 'declined' => ['Declined', 'num'], 'win' => ['Win %', 'pct'], 'value' => ['Accepted value', 'money']], 'rows' => $byOwner],
            ],
        ];
    }

    public function revenue(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $invoices = Invoice::query()->whereNotIn('status', ['draft', 'void'])->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('contact', fn ($q) => $q->whereIn('type', ['customer', 'both']))->get(['id', 'contact_id', 'subtotal', 'total', 'amount_paid', 'status']);
        $contacts = Contact::query()->whereIn('id', $invoices->pluck('contact_id')->unique())->get(['id', 'name', 'segment'])->keyBy('id');
        $open = Invoice::query()->whereIn('status', ['approved', 'partial'])->whereIn('contact_id', $contacts->keys())->get()->groupBy('contact_id');
        $rows = $invoices->groupBy('contact_id')->map(function ($g, $cid) use ($contacts, $open) {
            $c = $contacts[$cid] ?? null;

            return ['customer' => $c?->name ?? '—', 'segment' => Crm::SEGMENTS[$c?->segment] ?? '—', 'invoices' => $g->count(),
                'invoiced' => round((float) $g->sum('subtotal'), 2), 'incl' => round((float) $g->sum('total'), 2),
                'due' => round((float) ($open[$cid] ?? collect())->sum(fn ($i) => $i->balanceDue()), 2)];
        })->sortByDesc('invoiced')->values();
        $bySegment = $rows->groupBy('segment')->map(fn ($g, $seg) => ['segment' => $seg, 'customers' => $g->count(), 'invoiced' => round($g->sum('invoiced'), 2)])
            ->sortByDesc('invoiced')->values()->all();
        $total = $rows->sum('invoiced');
        $contracts = Contract::query()->where('status', 'signed')->get()->filter(fn (Contract $k) => in_array($k->state(), ['active', 'expiring'], true));

        return [
            'summary' => [
                ['Invoiced (excl. VAT)', Crm::money($total), $invoices->count().' invoices'],
                ['Customers invoiced', $rows->count()],
                ['Top 5 customers\' share', ($r = self::pct($rows->take(5)->sum('invoiced'), $total)) === null ? '—' : $r.'%'],
                ['Owed to us now (these customers)', Crm::money($rows->sum('due'))],
                ['Contracts in force', $contracts->count(), Crm::money($contracts->sum('value')).' contract value'],
            ],
            'tables' => [
                ['title' => 'By customer', 'columns' => ['customer' => ['Customer', 'text'], 'segment' => ['Kind', 'text'], 'invoices' => ['Invoices', 'num'], 'invoiced' => ['Invoiced excl. VAT', 'money'], 'incl' => ['Incl. VAT', 'money'], 'due' => ['Still owed (all time)', 'money']], 'rows' => $rows->all()],
                ['title' => 'By kind of customer', 'columns' => ['segment' => ['Kind', 'text'], 'customers' => ['Customers', 'num'], 'invoiced' => ['Invoiced excl. VAT', 'money']], 'rows' => $bySegment],
            ],
        ];
    }

    public function work(CarbonImmutable $from, CarbonImmutable $to): array
    {
        if (! Schema::hasTable('crm_time_entries')) {
            return ['summary' => [], 'tables' => []];
        }
        $entries = TimeEntry::query()->whereNull('started_at')->whereBetween('date', [$from->toDateString(), $to->toDateString()])->with(['user', 'project.customer'])->get();
        $byPerson = $entries->groupBy('user_id')->map(function ($g) {
            $bill = $g->where('is_billable', true);

            return ['person' => $g->first()->user?->name ?? '—', 'hours' => round($g->sum('minutes') / 60, 2), 'billable' => round($bill->sum('minutes') / 60, 2),
                'share' => self::pct($bill->sum('minutes'), $g->sum('minutes')), 'value' => round($g->sum(fn ($e) => $e->amount()), 2)];
        })->sortByDesc('hours')->values()->all();
        $byProject = $entries->groupBy('project_id')->map(function ($g) {
            $p = $g->first()->project;

            return ['project' => $p ? $p->number.' '.$p->name : '—', 'customer' => $p?->customer?->name ?? '—', 'hours' => round($g->sum('minutes') / 60, 2),
                'value' => round($g->sum(fn ($e) => $e->amount()), 2), 'unbilled' => round($g->whereNull('invoice_id')->sum(fn ($e) => $e->amount()), 2)];
        })->sortByDesc('hours')->values()->all();
        $completed = Project::query()->whereBetween('completed_at', [$from, $to])->get(['id', 'due_date', 'completed_at']);
        $late = Project::query()->whereIn('status', Project::OPEN)->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString())->count();
        $mins = $entries->sum('minutes');

        return [
            'summary' => [
                ['Hours logged', number_format($mins / 60, 1)],
                ['Billable share', ($r = self::pct($entries->where('is_billable', true)->sum('minutes'), $mins)) === null ? '—' : $r.'%'],
                ['Billable value', Crm::money($entries->sum(fn ($e) => $e->amount()))],
                ['Projects completed', $completed->count(), ($r = self::pct($completed->filter(fn ($p) => ! $p->due_date || $p->completed_at->toDateString() <= $p->due_date->toDateString())->count(), $completed->count())) === null ? null : $r.'% on time'],
                ['Projects late now', $late],
            ],
            'tables' => [
                ['title' => 'Time by person', 'columns' => ['person' => ['Person', 'text'], 'hours' => ['Hours', 'num'], 'billable' => ['Billable hours', 'num'], 'share' => ['Billable %', 'pct'], 'value' => ['Billable value', 'money']], 'rows' => $byPerson],
                ['title' => 'Time by project', 'columns' => ['project' => ['Project', 'text'], 'customer' => ['Customer', 'text'], 'hours' => ['Hours', 'num'], 'value' => ['Billable value', 'money'], 'unbilled' => ['Not invoiced yet', 'money']], 'rows' => $byProject],
            ],
        ];
    }

    public function support(CarbonImmutable $from, CarbonImmutable $to): array
    {
        if (! Schema::hasColumn('support_tickets', 'contact_id')) {
            return ['summary' => [], 'tables' => []];
        }
        $opened = SupportTicket::query()->whereNotNull('contact_id')->whereBetween('created_at', [$from, $to])->with('customer')->get();
        $resolved = SupportTicket::query()->whereNotNull('contact_id')->whereBetween('resolved_at', [$from, $to])->count();
        $responded = $opened->filter(fn ($t) => $t->first_response_at);
        $hours = $responded->map(fn ($t) => $t->created_at->diffInMinutes($t->first_response_at) / 60);
        $rows = $opened->groupBy('contact_id')->map(function ($g) {
            $r = $g->filter(fn ($t) => $t->first_response_at)->map(fn ($t) => $t->created_at->diffInMinutes($t->first_response_at) / 60);

            return ['customer' => $g->first()->customer?->name ?? '—', 'opened' => $g->count(), 'open' => $g->whereIn('status', ['open', 'awaiting_reply'])->count(),
                'response' => $r->isEmpty() ? null : round($r->avg(), 1)];
        })->sortByDesc('opened')->values()->all();

        return [
            'summary' => [
                ['Tickets opened', $opened->count()],
                ['Tickets resolved', $resolved],
                ['Average first response', $hours->isEmpty() ? '—' : number_format($hours->avg(), 1).' h'],
                ['Answered within 1 working day', ($r = self::pct($hours->filter(fn ($h) => $h <= 24)->count(), $hours->count())) === null ? '—' : $r.'%'],
                ['Still waiting for a first reply', $opened->count() - $responded->count()],
            ],
            'tables' => [
                ['title' => 'By customer', 'columns' => ['customer' => ['Customer', 'text'], 'opened' => ['Opened', 'num'], 'open' => ['Still open', 'num'], 'response' => ['Avg first response (h)', 'num']], 'rows' => $rows],
            ],
        ];
    }

    public function credentials(): array
    {
        if (! PortalService::ready()) {
            return ['summary' => [], 'tables' => []];
        }
        $board = app(CredentialService::class)->board();
        $rows = $board->map(fn ($r) => [
            'customer' => $r['customer']->name, 'segment' => Crm::SEGMENTS[$r['customer']->segment] ?? '—',
            'score' => $r['score'], 'ok' => $r['ok'].' / '.$r['required'],
            'missing' => collect($r['items'])->where('state', 'missing')->pluck('short')->implode(', ') ?: '—',
            'expired' => $r['expired'], 'expiring' => $r['expiring'], 'pending' => $r['pending'],
        ])->sortBy(fn ($r) => $r['score'] ?? 101)->values()->all();
        $req = $board->where('required', '>', 0);
        $soon = Credential::query()->current()->where('status', 'verified')->whereBetween('expires_on', [now()->toDateString(), now()->addDays(90)->toDateString()])
            ->with('customer')->orderBy('expires_on')->get()
            ->map(fn (Credential $c) => ['customer' => $c->customer?->name ?? '—', 'document' => $c->shortLabel(), 'number' => $c->number ?? '—', 'expires' => $c->expires_on->format('Y-m-d'), 'days' => $c->daysLeft()])->all();

        return [
            'summary' => [
                ['Customers fully compliant', $req->filter(fn ($r) => $r['ok'] === $r['required'])->count().' / '.$req->count()],
                ['Average compliance', $req->isEmpty() ? '—' : (int) round($req->avg('score')).'%'],
                ['Expired documents', $board->sum('expired')],
                ['Expiring soon', $board->sum('expiring'), 'within '.Credential::warnDays().' days'],
                ['Waiting for review', $board->sum('pending')],
            ],
            'tables' => [
                ['title' => 'By customer (least compliant first)', 'columns' => ['customer' => ['Customer', 'text'], 'segment' => ['Kind', 'text'], 'score' => ['Compliance %', 'pct'], 'ok' => ['In order', 'text'],
                    'missing' => ['Missing', 'text'], 'expired' => ['Expired', 'num'], 'expiring' => ['Expiring', 'num'], 'pending' => ['To check', 'num']], 'rows' => $rows],
                ['title' => 'Expiring in the next 90 days', 'columns' => ['customer' => ['Customer', 'text'], 'document' => ['Document', 'text'], 'number' => ['Number', 'text'], 'expires' => ['Expires', 'text'], 'days' => ['Days left', 'num']], 'rows' => $soon],
            ],
        ];
    }

    /** One report as CSV (every table, one after the other). */
    public function csv(array $report): string
    {
        $out = fopen('php://temp', 'r+');
        foreach ($report['summary'] as $s) {
            fputcsv($out, [self::safe($s[0]), self::safe((string) $s[1]), self::safe((string) ($s[2] ?? ''))]);
        }
        foreach ($report['tables'] as $t) {
            fputcsv($out, []);
            fputcsv($out, [self::safe($t['title'])]);
            fputcsv($out, array_map(fn ($c) => $c[0], array_values($t['columns'])));
            foreach ($t['rows'] as $row) {
                fputcsv($out, array_map(fn ($k) => self::safe((string) ($row[$k] ?? '')), array_keys($t['columns'])));
            }
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /** Stop spreadsheet formula injection from customer-entered names. */
    private static function safe(string $v): string
    {
        return $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($v) ? "'".$v : $v;
    }
}
