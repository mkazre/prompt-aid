<?php

namespace App\Services\Crm;

use App\Models\Accounting\Contact;
use App\Models\Crm\Contract;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadStatus;
use App\Models\Crm\Proposal;
use App\Models\Crm\Reminder;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Numbers for the CRM dashboard. */
class CrmAnalytics
{
    public function dashboard(?User $me = null): array
    {
        $now = now();
        $open = Lead::query()->open();
        $since = $now->copy()->subDays(90)->startOfDay();
        $decided = Lead::query()->where(fn ($q) => $q->whereNotNull('contact_id')->orWhere('is_lost', true))->where('updated_at', '>=', $since)->get();
        $won90 = $decided->whereNotNull('contact_id')->count();
        $contracts = Contract::query()->where('status', 'signed')->get();

        return [
            'open_leads' => (clone $open)->count(),
            'pipeline' => (float) (clone $open)->sum('value'),
            'new_month' => Lead::query()->where('created_at', '>=', $now->copy()->startOfMonth())->count(),
            'won_month' => Lead::query()->where('converted_at', '>=', $now->copy()->startOfMonth())->count(),
            'win_rate' => $decided->count() ? round($won90 / $decided->count() * 100) : null,
            'proposals_open' => Proposal::query()->whereIn('status', Proposal::OPEN)->count(),
            'proposals_open_value' => (float) Proposal::query()->whereIn('status', Proposal::OPEN)->sum('total'),
            'accepted_month' => (float) Proposal::query()->where('status', 'accepted')->where('decided_at', '>=', $now->copy()->startOfMonth())->sum('total'),
            'customers' => Contact::query()->whereIn('type', ['customer', 'both'])->where('is_active', true)->count(),
            'contracts_active' => $contracts->filter(fn (Contract $c) => in_array($c->state(), ['active', 'expiring', 'not_started'], true))->count(),
            'contracts_expiring' => $contracts->filter(fn (Contract $c) => $c->state() === 'expiring')->sortBy(fn ($c) => $c->end_date)->values(),
            'awaiting_signature' => Contract::query()->where('status', 'sent')->count(),
            'stages' => $this->stages(),
            'sources' => $this->sources(),
            'monthly' => $this->monthly(12),
            'reminders' => $me ? Reminder::query()->where('user_id', $me->id)->whereNull('done_at')->where('remind_at', '<=', $now->copy()->endOfDay()->addDays(7))->orderBy('remind_at')->limit(10)->get() : collect(),
            'stale' => Lead::query()->open()->where(fn ($q) => $q->whereNull('last_contacted_at')->where('created_at', '<', $now->copy()->subDays(7))
                ->orWhere('last_contacted_at', '<', $now->copy()->subDays(14)))->count(),
        ] + $this->work($me) + $this->portal();
    }

    /** Credentials, business portal and business support (release C). */
    public function portal(): array
    {
        if (! \App\Services\Crm\PortalService::ready()) {
            return ['cred_ready' => false];
        }
        $cur = \App\Models\Crm\Credential::query()->current()->whereHas('customer', fn ($q) => $q->where('is_active', true));
        $warn = now()->addDays(\App\Models\Crm\Credential::warnDays())->toDateString();

        return [
            'cred_ready' => true,
            'cred_pending' => (clone $cur)->where('status', 'pending')->count(),
            'cred_expired' => (clone $cur)->where('status', 'verified')->whereNotNull('expires_on')->where('expires_on', '<', now()->toDateString())->count(),
            'cred_expiring' => (clone $cur)->where('status', 'verified')->whereBetween('expires_on', [now()->toDateString(), $warn])->count(),
            'portal_users' => \App\Models\Crm\Person::query()->where('portal_enabled', true)->whereNotNull('user_id')->count(),
            'biz_tickets' => \App\Models\SupportTicket::query()->whereNotNull('contact_id')->where('status', 'open')->count(),
        ];
    }

    /** Projects, tasks and time for the dashboard (release B). */
    public function work(?User $me): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('crm_projects')) {
            return ['projects_open' => 0, 'projects_late' => 0, 'unbilled_value' => 0.0, 'unbilled_minutes' => 0, 'my_tasks' => collect(), 'my_week_minutes' => 0];
        }
        $unbilled = \App\Models\Crm\TimeEntry::query()->where('is_billable', true)->whereNull('invoice_id')->whereNull('started_at')
            ->whereHas('project', fn ($q) => $q->where('billing_type', 'hourly'))->get(['minutes', 'hourly_rate']);

        return [
            'projects_open' => \App\Models\Crm\Project::query()->open()->count(),
            'projects_late' => \App\Models\Crm\Project::query()->open()->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString())->count(),
            'unbilled_minutes' => (int) $unbilled->sum('minutes'),
            'unbilled_value' => round($unbilled->sum(fn ($t) => $t->minutes / 60 * (float) $t->hourly_rate), 2),
            'my_tasks' => $me ? \App\Models\Crm\Task::query()->open()->where('assignee_id', $me->id)->with(['project.customer', 'customer'])
                ->orderByRaw('due_date IS NULL')->orderBy('due_date')->limit(8)->get() : collect(),
            'my_week_minutes' => $me ? (int) \App\Models\Crm\TimeEntry::query()->where('user_id', $me->id)->whereNull('started_at')
                ->whereBetween('date', [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()])->sum('minutes') : 0,
        ];
    }

    /** Open leads per board stage: count and value. */
    public function stages(): array
    {
        $rows = Lead::query()->open()->selectRaw('status_id, COUNT(*) n, COALESCE(SUM(value), 0) v')->groupBy('status_id')->get()->keyBy('status_id');

        return LeadStatus::query()->where('is_active', true)->orderBy('sort')->get()
            ->map(fn (LeadStatus $s) => ['name' => $s->name, 'color' => $s->color, 'count' => (int) ($rows[$s->id]->n ?? 0), 'value' => (float) ($rows[$s->id]->v ?? 0)])->all();
    }

    /** Leads per source over the last 12 months, with how many were won. */
    public function sources(): array
    {
        return Lead::query()->where('created_at', '>=', now()->subYear())->with('source')->get()
            ->groupBy(fn (Lead $l) => $l->source?->name ?? 'Not recorded')
            ->map(fn ($g, $name) => ['name' => $name, 'leads' => $g->count(), 'won' => $g->whereNotNull('contact_id')->count()])
            ->sortByDesc('leads')->values()->all();
    }

    /** New leads and won leads per month. */
    public function monthly(int $months): array
    {
        $from = now()->startOfMonth()->subMonths($months - 1);
        $new = Lead::query()->where('created_at', '>=', $from)->get(['created_at'])->groupBy(fn ($l) => $l->created_at->format('Y-m'))->map->count();
        $won = Lead::query()->where('converted_at', '>=', $from)->get(['converted_at'])->groupBy(fn ($l) => $l->converted_at->format('Y-m'))->map->count();
        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $m = $from->copy()->addMonths($i);
            $out[] = ['label' => $m->format('M'), 'key' => $m->format('Y-m'), 'new' => (int) ($new[$m->format('Y-m')] ?? 0), 'won' => (int) ($won[$m->format('Y-m')] ?? 0)];
        }

        return $out;
    }

    public static function monthStart(): Carbon
    {
        return now()->startOfMonth();
    }
}
