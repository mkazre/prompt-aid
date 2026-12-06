<?php

namespace App\Support\Search;

use App\Filament\Resources;
use App\Models;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\Contracts\GlobalSearchProvider;
use Filament\GlobalSearch\Providers\DefaultGlobalSearchProvider;
use Filament\Navigation\NavigationItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Staff top-bar search: live results across patients, doctors, bookings, trips, orders, lab requests,
 * people, CRM, sales, accounting and HR, plus "go to" menu pages. Each source only shows when the user
 * may open that part of the panel. Ctrl/⌘ + K opens it.
 */
class SystemSearch implements GlobalSearchProvider
{
    public const PER_SOURCE = 5;

    public function getResults(string $query): ?GlobalSearchResults
    {
        $query = trim($query);
        $out = GlobalSearchResults::make();
        if (mb_strlen($query) < 2) {
            return $out;
        }

        if ($pages = $this->pages($query)) {
            $out->category('Go to', $pages);
        }

        $seen = [];
        foreach ($this->sources() as $s) {
            [$label, $resource] = [$s['label'], $s['resource']];
            if (! class_exists($resource) || ! class_exists($s['model']) || ! $this->allowed($resource)) {
                continue;
            }
            try {
                $rows = $this->search($s, $query);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            if ($rows->isEmpty()) {
                continue;
            }
            $seen[] = $resource;
            $out->category($label, $rows->map(fn (Model $r) => new GlobalSearchResult(
                title: (string) ($s['title']($r) ?: '#'.$r->getKey()),
                url: $this->url($resource, $r, $s),
                details: array_filter($s['details']($r), fn ($v) => $v !== null && $v !== ''),
            ))->all());
        }

        // Anything else that Filament can search itself (resources with a title attribute not covered above).
        $covered = array_column($this->sources(), 'resource');
        foreach (Filament::getResources() as $resource) {
            if (in_array($resource, $covered, true) || ! $resource::canGloballySearch()) {
                continue;
            }
            try {
                $results = $resource::getGlobalSearchResults($query);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            if ($results->count()) {
                $out->category($resource::getPluralModelLabel(), $results);
            }
        }

        return $out;
    }

    private function allowed(string $resource): bool
    {
        try {
            return $resource::canViewAny();
        } catch (\Throwable) {
            return false;
        }
    }

    private function search(array $s, string $term)
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';
        $q = $s['model']::query();
        if (isset($s['scope'])) {
            $q = $s['scope']($q);
        }
        $q->where(function (Builder $w) use ($s, $like) {
            foreach ($s['cols'] as $c) {
                $w->orWhere($c, 'like', $like);
            }
            foreach ($s['rel'] ?? [] as $rel => $cols) {
                $w->orWhereHas($rel, function (Builder $h) use ($cols, $like) {
                    $h->where(function (Builder $x) use ($cols, $like) {
                        foreach ($cols as $c) {
                            $x->orWhere($c, 'like', $like);
                        }
                    });
                });
            }
        });

        return $q->with($s['with'] ?? [])->latest($s['order'] ?? 'id')->limit(self::PER_SOURCE)->get();
    }

    private function url(string $resource, Model $r, array $s): string
    {
        foreach (['view', 'edit'] as $page) {
            if ($resource::hasPage($page)) {
                try {
                    return $resource::getUrl($page, ['record' => $r]);
                } catch (\Throwable) {
                }
            }
        }

        return $resource::getUrl('index', ['search' => $s['ref']($r)]);
    }

    /** Menu pages whose name matches, e.g. "payroll" → Payroll runs. */
    private function pages(string $term): array
    {
        $panel = Filament::getCurrentPanel();
        if (! $panel) {
            return [];
        }
        $hits = [];
        foreach ($panel->getNavigation() as $group) {
            foreach ($group->getItems() as $item) {
                /** @var NavigationItem $item */
                $label = (string) $item->getLabel();
                $groupLabel = (string) ($group->getLabel() ?? '');
                if (Str::contains(Str::lower($label.' '.$groupLabel), Str::lower($term)) && $item->getUrl()) {
                    $hits[] = new GlobalSearchResult(title: $label, url: $item->getUrl(), details: $groupLabel ? ['In' => $groupLabel] : []);
                }
                if (count($hits) >= 6) {
                    return $hits;
                }
            }
        }

        return $hits;
    }

    private function sources(): array
    {
        $who = fn (?Model $p) => $p?->user?->name;
        $money = fn ($v) => 'R '.number_format((float) $v, 2, '.', ' ');
        $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('j M Y') : null;
        $st = fn ($v) => $v ? Str::headline((string) $v) : null;

        return [
            ['label' => 'Patients', 'resource' => Resources\PatientProfiles\PatientProfileResource::class, 'model' => Models\PatientProfile::class,
                'cols' => ['emergency_contact_name'], 'rel' => ['user' => ['name', 'email', 'phone']], 'with' => ['user'],
                'title' => fn ($r) => $r->user?->name, 'ref' => fn ($r) => $r->user?->email, 'details' => fn ($r) => ['Email' => $r->user?->email, 'Phone' => $r->user?->phone]],
            ['label' => 'Doctors', 'resource' => Resources\DoctorProfiles\DoctorProfileResource::class, 'model' => Models\DoctorProfile::class,
                'cols' => ['specialization', 'registration_no'], 'rel' => ['user' => ['name', 'email', 'phone']], 'with' => ['user'],
                'title' => fn ($r) => $r->user?->name, 'ref' => fn ($r) => $r->user?->name, 'details' => fn ($r) => ['Speciality' => $r->specialization, 'Reg. no.' => $r->registration_no]],
            ['label' => 'Appointments', 'resource' => Resources\Appointments\AppointmentResource::class, 'model' => Models\Appointment::class,
                'cols' => ['booking_ref', 'reason'], 'rel' => ['patient.user' => ['name', 'email', 'phone'], 'doctor.user' => ['name']], 'with' => ['patient.user', 'doctor.user'],
                'title' => fn ($r) => trim(($r->booking_ref ?: '#'.$r->id).' · '.$who($r->patient)), 'ref' => fn ($r) => $r->booking_ref,
                'details' => fn ($r) => ['Date' => $date($r->date), 'Doctor' => $who($r->doctor), 'Status' => $st($r->status)]],
            ['label' => 'Shuttle trips', 'resource' => Resources\Rides\RideResource::class, 'model' => Models\Ride::class,
                'cols' => ['ride_ref', 'pickup_address', 'dropoff_address'], 'rel' => ['patient.user' => ['name', 'phone'], 'driver.user' => ['name']], 'with' => ['patient.user'],
                'title' => fn ($r) => trim(($r->ride_ref ?: '#'.$r->id).' · '.$who($r->patient)), 'ref' => fn ($r) => $r->ride_ref,
                'details' => fn ($r) => ['To' => Str::limit((string) $r->dropoff_address, 40), 'Status' => $st($r->status)]],
            ['label' => 'Pharmacy orders', 'resource' => Resources\Orders\OrderResource::class, 'model' => Models\Order::class,
                'cols' => ['order_no'], 'rel' => ['patient.user' => ['name', 'phone'], 'pharmacy' => ['name']], 'with' => ['patient.user', 'pharmacy'],
                'title' => fn ($r) => trim(($r->order_no ?: '#'.$r->id).' · '.$who($r->patient)), 'ref' => fn ($r) => $r->order_no,
                'details' => fn ($r) => ['Pharmacy' => $r->pharmacy?->name, 'Total' => $money($r->total), 'Status' => $st($r->status)]],
            ['label' => 'Lab requests', 'resource' => Resources\LabRequests\LabRequestResource::class, 'model' => Models\LabRequest::class,
                'cols' => ['request_ref'], 'rel' => ['patient.user' => ['name', 'phone']], 'with' => ['patient.user'],
                'title' => fn ($r) => trim(($r->request_ref ?: '#'.$r->id).' · '.$who($r->patient)), 'ref' => fn ($r) => $r->request_ref, 'details' => fn ($r) => ['Status' => $st($r->status)]],
            ['label' => 'Users', 'resource' => Resources\Users\UserResource::class, 'model' => Models\User::class,
                'cols' => ['name', 'email', 'phone'], 'title' => fn ($r) => $r->name, 'ref' => fn ($r) => $r->email,
                'details' => fn ($r) => ['Email' => $r->email, 'Role' => $st($r->role)]],
            ['label' => 'Pharmacies', 'resource' => Resources\Pharmacies\PharmacyResource::class, 'model' => Models\Pharmacy::class,
                'cols' => ['name', 'email', 'phone', 'city'], 'title' => fn ($r) => $r->name, 'ref' => fn ($r) => $r->name, 'details' => fn ($r) => ['City' => $r->city]],
            ['label' => 'Clinics', 'resource' => Resources\Clinics\ClinicResource::class, 'model' => Models\Clinic::class,
                'cols' => ['name', 'email', 'phone', 'city'], 'title' => fn ($r) => $r->name, 'ref' => fn ($r) => $r->name, 'details' => fn ($r) => ['City' => $r->city]],
            ['label' => 'Products', 'resource' => Resources\Products\ProductResource::class, 'model' => Models\Product::class,
                'cols' => ['name', 'category'], 'title' => fn ($r) => $r->name, 'ref' => fn ($r) => $r->name, 'details' => fn ($r) => ['Price' => $money($r->price)]],
            ['label' => 'Support tickets', 'resource' => Resources\SupportTickets\SupportTicketResource::class, 'model' => Models\SupportTicket::class,
                'cols' => ['reference', 'subject'], 'rel' => ['user' => ['name', 'email']], 'with' => ['user'],
                'title' => fn ($r) => trim($r->reference.' · '.$r->subject), 'ref' => fn ($r) => $r->reference, 'details' => fn ($r) => ['From' => $r->user?->name, 'Status' => $st($r->status)]],
            ['label' => 'Provider applications', 'resource' => Resources\ProviderApplications\ProviderApplicationResource::class, 'model' => Models\ProviderApplication::class,
                'cols' => ['business_name', 'contact_name', 'email', 'phone'], 'title' => fn ($r) => $r->business_name ?: $r->contact_name, 'ref' => fn ($r) => $r->email,
                'details' => fn ($r) => ['Type' => $st($r->type), 'Status' => $st($r->status)]],
            ['label' => 'Website messages', 'resource' => Resources\ContactMessages\ContactMessageResource::class, 'model' => Models\ContactMessage::class,
                'cols' => ['name', 'email', 'subject'], 'title' => fn ($r) => trim($r->name.' · '.$r->subject), 'ref' => fn ($r) => $r->email, 'details' => fn ($r) => ['Email' => $r->email]],
            ['label' => 'Leads', 'resource' => Resources\Crm\Leads\LeadResource::class, 'model' => Models\Crm\Lead::class,
                'cols' => ['reference', 'name', 'company', 'email', 'phone'], 'title' => fn ($r) => $r->company ?: $r->name, 'ref' => fn ($r) => $r->reference,
                'details' => fn ($r) => ['Contact' => $r->company ? $r->name : null, 'Ref' => $r->reference]],
            ['label' => 'Customers', 'resource' => Resources\Crm\Customers\CustomerResource::class, 'model' => Models\Accounting\Contact::class,
                'scope' => fn ($q) => $q->whereIn('type', ['customer', 'both']), 'cols' => ['name', 'email', 'phone', 'vat_number', 'registration_number'],
                'title' => fn ($r) => $r->name, 'ref' => fn ($r) => $r->name, 'details' => fn ($r) => ['Email' => $r->email]],
            ['label' => 'Opportunities', 'resource' => Resources\Sales\Opportunities\OpportunityResource::class, 'model' => Models\Sales\Opportunity::class,
                'scope' => fn ($q) => \App\Services\Sales\Sales::visible($q), 'cols' => ['number', 'name'], 'rel' => ['customer' => ['name']], 'with' => ['customer', 'stage'],
                'title' => fn ($r) => $r->label(), 'ref' => fn ($r) => $r->number, 'details' => fn ($r) => ['Customer' => $r->customer?->name, 'Stage' => $r->stage?->name, 'Amount' => $money($r->amount)]],
            ['label' => 'Proposals', 'resource' => Resources\Crm\Proposals\ProposalResource::class, 'model' => Models\Crm\Proposal::class,
                'cols' => ['number', 'subject'], 'rel' => ['customer' => ['name']], 'with' => ['customer'],
                'title' => fn ($r) => trim($r->number.' · '.$r->subject), 'ref' => fn ($r) => $r->number, 'details' => fn ($r) => ['Customer' => $r->customer?->name, 'Total' => $money($r->total)]],
            ['label' => 'Contracts', 'resource' => Resources\Crm\Contracts\ContractResource::class, 'model' => Models\Crm\Contract::class,
                'cols' => ['number', 'subject'], 'rel' => ['customer' => ['name']], 'with' => ['customer'],
                'title' => fn ($r) => trim($r->number.' · '.$r->subject), 'ref' => fn ($r) => $r->number, 'details' => fn ($r) => ['Customer' => $r->customer?->name, 'Status' => $st($r->status)]],
            ['label' => 'Invoices (accounting)', 'resource' => Resources\Accounting\Invoices\InvoiceResource::class, 'model' => Models\Accounting\Invoice::class,
                'cols' => ['number', 'reference'], 'rel' => ['contact' => ['name']], 'with' => ['contact'],
                'title' => fn ($r) => trim(($r->number ?: 'Draft').' · '.$r->contact?->name), 'ref' => fn ($r) => $r->number ?: $r->contact?->name,
                'details' => fn ($r) => ['Total' => $money($r->total), 'Status' => $st($r->status)]],
            ['label' => 'Employees', 'resource' => Resources\Payroll\Employees\EmployeeResource::class, 'model' => Models\Accounting\Employee::class,
                'cols' => ['name', 'employee_number', 'email', 'phone', 'job_title'], 'title' => fn ($r) => $r->name, 'ref' => fn ($r) => $r->name,
                'details' => fn ($r) => ['No.' => $r->employee_number, 'Job' => $r->job_title]],
            ['label' => 'Job applicants', 'resource' => Resources\Talent\Applicants\JobApplicationResource::class, 'model' => Models\Hr\JobApplication::class,
                'cols' => ['first_name', 'last_name', 'email', 'phone'], 'title' => fn ($r) => trim($r->first_name.' '.$r->last_name), 'ref' => fn ($r) => $r->email,
                'details' => fn ($r) => ['Email' => $r->email, 'Stage' => $st($r->stage)]],
        ];
    }
}
