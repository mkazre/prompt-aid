<?php

namespace App\Services\Crm;

use App\Filament\Resources\Crm\Projects\ProjectResource;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\TaxRate;
use App\Models\Crm\Milestone;
use App\Models\Crm\Project;
use App\Models\Crm\Proposal;
use App\Models\Crm\TimeEntry;
use App\Models\User;
use App\Services\Accounting\DocumentService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Customer projects: set-up, status, progress, and billing (time → invoice, milestone → invoice). */
class ProjectService
{
    public function __construct(private ActivityService $activities) {}

    public function save(Project $p, array $d, ?User $by): Project
    {
        if (trim((string) ($d['name'] ?? '')) === '') {
            throw ValidationException::withMessages(['name' => 'Give the project a name.']);
        }
        if (empty($d['contact_id'])) {
            throw ValidationException::withMessages(['contact_id' => 'Choose the customer.']);
        }
        if (! empty($d['start_date']) && ! empty($d['due_date']) && Carbon::parse($d['due_date'])->lt(Carbon::parse($d['start_date']))) {
            throw ValidationException::withMessages(['due_date' => 'The due date must be on or after the start date.']);
        }
        $billing = $d['billing_type'] ?? $p->billing_type ?? 'hourly';
        if (! array_key_exists($billing, Project::BILLING)) {
            throw ValidationException::withMessages(['billing_type' => 'Choose how the project is billed.']);
        }
        if ($p->exists && (int) $p->contact_id !== (int) $d['contact_id'] && ($p->timeEntries()->whereNotNull('invoice_id')->exists() || $p->milestones()->whereNotNull('invoice_id')->exists())) {
            throw ValidationException::withMessages(['contact_id' => 'Work on this project has been invoiced, so the customer can\'t change.']);
        }
        $num = fn ($v) => isset($v) && $v !== '' ? round(max((float) $v, 0), 2) : null;

        return DB::transaction(function () use ($p, $d, $by, $billing, $num) {
            $new = ! $p->exists;
            $p->fill([
                'name' => trim($d['name']), 'contact_id' => (int) $d['contact_id'], 'owner_id' => $d['owner_id'] ?? $p->owner_id ?? $by?->id,
                'start_date' => $d['start_date'] ?? null, 'due_date' => $d['due_date'] ?? null, 'billing_type' => $billing,
                'fixed_price' => $billing === 'fixed' ? $num($d['fixed_price'] ?? null) : null,
                'hourly_rate' => $billing === 'hourly' ? $num($d['hourly_rate'] ?? null) : null,
                'budget_hours' => $num($d['budget_hours'] ?? null), 'account_id' => $d['account_id'] ?? null,
                'description' => $d['description'] ?? null,
                'proposal_id' => $d['proposal_id'] ?? $p->proposal_id, 'contract_id' => $d['contract_id'] ?? $p->contract_id,
            ]);
            if ($new) {
                $p->status = $d['status'] ?? 'not_started';
                $p->created_by = $by?->id;
            }
            $p->save();
            if (! $p->number) {
                $p->update(['number' => (AccountingSetting::current()->project_prefix ?: 'PRJ-').str_pad((string) $p->id, 4, '0', STR_PAD_LEFT)]);
            }
            $members = collect($d['members'] ?? ($new ? [] : $p->members()->pluck('users.id')->all()))->map(fn ($id) => (int) $id)
                ->push((int) $p->owner_id)->filter()->unique()
                ->filter(fn ($id) => ($u = User::query()->find($id)) && Crm::can('view', $u))->values()->all();
            $before = $p->members()->pluck('users.id')->all();
            $p->members()->sync($members);
            $added = array_diff($members, $before, [$by?->id]);
            if ($added) {
                Crm::notify(User::query()->whereIn('id', $added)->get(), 'Added to project '.$p->number, $p->name.' · '.($p->customer?->name ?? ''),
                    ProjectResource::getUrl('edit', ['record' => $p->id], panel: 'admin'), 'info', 'heroicon-o-rectangle-stack');
            }
            if ($new) {
                $this->activities->log('customer', $p->contact_id, 'system', 'Project '.$p->number.' started: '.$p->name, null, $by);
            }

            return $p->fresh(['members', 'customer']);
        });
    }

    public function setStatus(Project $p, string $status, ?User $by): Project
    {
        if (! array_key_exists($status, Project::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }
        if ($status === $p->status) {
            return $p;
        }
        if ($status === 'completed' && ($open = $p->tasks()->open()->count())) {
            throw ValidationException::withMessages(['status' => $open.' task'.($open === 1 ? ' is' : 's are').' still open: finish '.($open === 1 ? 'it' : 'them').' first.']);
        }
        if ($status === 'completed' && $p->timeEntries()->whereNotNull('started_at')->exists()) {
            throw ValidationException::withMessages(['status' => 'A timer is still running on this project.']);
        }
        $p->update(['status' => $status, 'completed_at' => $status === 'completed' ? now() : null]);
        $this->activities->log('customer', $p->contact_id, 'system', 'Project '.$p->number.' '.mb_strtolower(Project::STATUSES[$status]), null, $by);

        return $p;
    }

    /** Accepted proposal → project at the proposal's price (excl. VAT). */
    public function fromProposal(Proposal $pr, ?User $by): Project
    {
        if (! $pr->contact_id) {
            throw ValidationException::withMessages(['proposal' => 'Convert the lead to a customer first.']);
        }
        if ($pr->status !== 'accepted') {
            throw ValidationException::withMessages(['proposal' => 'Only accepted proposals become projects.']);
        }
        if ($existing = Project::query()->where('proposal_id', $pr->id)->first()) {
            throw ValidationException::withMessages(['proposal' => 'This proposal is already project '.$existing->number.'.']);
        }
        $pr->loadMissing('lines');

        return $this->save(new Project, ['name' => $pr->subject, 'contact_id' => $pr->contact_id, 'proposal_id' => $pr->id, 'owner_id' => $pr->assigned_to,
            'billing_type' => 'fixed', 'fixed_price' => $pr->subtotal, 'account_id' => $pr->lines->pluck('account_id')->filter()->first(),
            'start_date' => now()->toDateString(), 'description' => 'From proposal '.$pr->number.'.'], $by);
    }

    /** Progress and money for the project page and lists. */
    public function summary(Project $p): array
    {
        $tasks = $p->tasks()->selectRaw("COUNT(*) AS n, SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) AS done")->first();
        $time = $p->timeEntries()->whereNull('started_at')->get(['minutes', 'is_billable', 'hourly_rate', 'invoice_id']);
        $minutes = (int) $time->sum('minutes');
        $unbilled = $time->filter(fn ($t) => $t->is_billable && ! $t->invoice_id);
        $invoiced = Invoice::query()->where('origin_type', Project::class)->where('origin_id', $p->id)->where('status', '!=', 'void')->sum('subtotal');

        return [
            'tasks' => (int) $tasks->n, 'tasks_done' => (int) $tasks->done,
            'progress' => $tasks->n ? (int) round($tasks->done / $tasks->n * 100) : ($p->status === 'completed' ? 100 : 0),
            'minutes' => $minutes, 'billable_minutes' => (int) $time->where('is_billable', true)->sum('minutes'),
            'unbilled_minutes' => (int) $unbilled->sum('minutes'), 'unbilled_amount' => round($unbilled->sum(fn ($t) => $t->minutes / 60 * (float) $t->hourly_rate), 2),
            'budget_used' => $p->budget_hours ? (int) round($minutes / 60 / $p->budget_hours * 100) : null,
            'invoiced' => (float) $invoiced,
            'milestones' => $p->milestones()->count(), 'milestones_done' => $p->milestones()->whereNotNull('completed_at')->count(),
        ];
    }

    /** Hourly project: unbilled billable time up to a date → one draft invoice, a line per task and rate. */
    public function invoiceTime(Project $p, ?string $upTo, ?User $by): Invoice
    {
        if ($p->billing_type !== 'hourly') {
            throw ValidationException::withMessages(['project' => 'Only hourly projects bill their time.']);
        }
        if (! $p->account_id) {
            throw ValidationException::withMessages(['account_id' => 'Choose the income account on the project first.']);
        }
        $entries = $p->timeEntries()->with('task')->where('is_billable', true)->whereNull('invoice_id')->whereNull('started_at')->where('minutes', '>', 0)
            ->when($upTo, fn ($q) => $q->whereDate('date', '<=', $upTo))->orderBy('date')->get();
        if ($entries->isEmpty()) {
            throw ValidationException::withMessages(['project' => 'There is no unbilled time to invoice.']);
        }
        $tax = TaxRate::defaultId();
        $from = $entries->min(fn ($e) => $e->date)->format('j M');
        $to = $entries->max(fn ($e) => $e->date)->format('j M Y');
        $lines = $entries->groupBy(fn ($e) => ($e->task_id ?? 0).'|'.number_format((float) $e->hourly_rate, 2, '.', ''))
            ->map(function ($g) use ($p, $tax) {
                $first = $g->first();
                $minutes = (int) $g->sum('minutes');
                $rate = (float) $first->hourly_rate;

                // Billed as one amount so 20 minutes is exactly a third of an hour (invoice quantities only keep 2 decimals).
                return ['account_id' => $p->account_id, 'tax_rate_id' => $tax, 'quantity' => 1, 'unit_price' => round($minutes / 60 * $rate, 2),
                    'description' => mb_substr($p->name.': '.($first->task?->title ?? 'general work').' · '.TimeEntry::format($minutes).' h at '.Crm::money($rate).'/h', 0, 255)];
            })->values()->all();

        return DB::transaction(function () use ($p, $by, $entries, $lines, $from, $to) {
            $inv = app(DocumentService::class)->save(new Invoice, [
                'contact_id' => $p->contact_id, 'date' => now()->toDateString(), 'due_date' => now()->addDays((int) AccountingSetting::current()->invoice_due_days)->toDateString(),
                'reference' => $p->number, 'notes' => 'Time on '.$p->name.', '.$from.' – '.$to, 'origin_type' => Project::class, 'origin_id' => $p->id, 'lines' => $lines,
            ], $by);
            TimeEntry::query()->whereIn('id', $entries->pluck('id'))->update(['invoice_id' => $inv->id]);
            $this->activities->log('customer', $p->contact_id, 'system', 'Project '.$p->number.': '.TimeEntry::format((int) $entries->sum('minutes')).' hours invoiced (draft)', null, $by);

            return $inv;
        });
    }

    public function saveMilestone(Project $p, ?Milestone $m, array $d): Milestone
    {
        if (trim((string) ($d['name'] ?? '')) === '') {
            throw ValidationException::withMessages(['name' => 'Name the milestone.']);
        }
        if ($m?->invoice_id && isset($d['amount']) && (float) $d['amount'] !== (float) $m->amount) {
            throw ValidationException::withMessages(['amount' => 'This milestone has been invoiced; its amount can\'t change.']);
        }
        $m ??= new Milestone(['project_id' => $p->id, 'sort' => (int) $p->milestones()->max('sort') + 1]);
        $m->fill(['name' => trim($d['name']), 'due_date' => $d['due_date'] ?? null,
            'amount' => isset($d['amount']) && $d['amount'] !== '' ? round(max((float) $d['amount'], 0), 2) : null])->save();

        return $m;
    }

    public function completeMilestone(Milestone $m, ?User $by): Milestone
    {
        $m->update(['completed_at' => $m->completed_at ? null : now()]);
        if ($m->completed_at) {
            $p = $m->project;
            $this->activities->log('customer', $p->contact_id, 'system', 'Project '.$p->number.': milestone "'.$m->name.'" reached', null, $by);
            if ($p->billing_type === 'fixed' && $m->amount && ! $m->invoice_id && $p->owner_id !== $by?->id) {
                Crm::notify($p->owner, 'Milestone reached: '.$m->name, $p->name.' · ready to invoice '.Crm::money($m->amount), ProjectResource::getUrl('edit', ['record' => $p->id], panel: 'admin'), 'success', 'heroicon-o-flag');
            }
        }

        return $m;
    }

    /** Fixed-price project: bill a milestone's amount as a draft invoice. */
    public function invoiceMilestone(Milestone $m, ?User $by): Invoice
    {
        $p = $m->project;
        if ($p->billing_type !== 'fixed') {
            throw ValidationException::withMessages(['milestone' => 'Only fixed-price projects bill by milestone.']);
        }
        if ($m->invoice_id) {
            throw ValidationException::withMessages(['milestone' => 'This milestone has already been invoiced.']);
        }
        if (! $m->amount) {
            throw ValidationException::withMessages(['milestone' => 'Give the milestone an amount first.']);
        }
        if (! $p->account_id) {
            throw ValidationException::withMessages(['account_id' => 'Choose the income account on the project first.']);
        }
        $billed = (float) $p->milestones()->whereNotNull('invoice_id')->sum('amount');
        if ($p->fixed_price && $billed + $m->amount > $p->fixed_price + 0.005) {
            throw ValidationException::withMessages(['milestone' => 'That would bill more than the fixed price ('.Crm::money($p->fixed_price).'; '.Crm::money($billed).' billed so far).']);
        }

        return DB::transaction(function () use ($m, $p, $by) {
            $inv = app(DocumentService::class)->save(new Invoice, [
                'contact_id' => $p->contact_id, 'date' => now()->toDateString(), 'due_date' => now()->addDays((int) AccountingSetting::current()->invoice_due_days)->toDateString(),
                'reference' => $p->number, 'notes' => $p->name.': '.$m->name, 'origin_type' => Project::class, 'origin_id' => $p->id,
                'lines' => [['account_id' => $p->account_id, 'tax_rate_id' => TaxRate::defaultId(), 'quantity' => 1, 'unit_price' => $m->amount, 'description' => mb_substr($p->name.': '.$m->name, 0, 255)]],
            ], $by);
            $m->update(['invoice_id' => $inv->id]);
            $this->activities->log('customer', $p->contact_id, 'system', 'Project '.$p->number.': milestone "'.$m->name.'" invoiced (draft)', null, $by);

            return $inv;
        });
    }
}
