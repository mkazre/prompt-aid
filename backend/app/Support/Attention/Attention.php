<?php

namespace App\Support\Attention;

use App\Filament\Resources;
use App\Models;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Live counters for the staff panel.
 *  - Sidebar: every menu item's own badge (things waiting for action), and for lists without one,
 *    how many records arrived since this person last opened that list.
 *  - Top bar: icons for the busiest lists (trips, bookings, orders, deals…), with the same counts.
 * The browser polls payload() every 20 seconds (public/assets/js/pa-attention.js).
 */
class Attention
{
    /** First visit: count what arrived in the last few days. */
    public const DEFAULT_DAYS = 3;

    public const TTL = 15;

    /** Lists that count "new since you last looked": key => [resource, query, date column]. */
    public static function newDefs(): array
    {
        return [
            'rides' => [Resources\Rides\RideResource::class, fn () => Models\Ride::query(), 'created_at'],
            'appointments' => [Resources\Appointments\AppointmentResource::class, fn () => Models\Appointment::query(), 'created_at'],
            'doctor_now' => [Resources\DoctorMatches\DoctorMatchRequestResource::class, fn () => Models\DoctorMatchRequest::query(), 'created_at'],
            'orders' => [Resources\Orders\OrderResource::class, fn () => Models\Order::query(), 'created_at'],
            'labs' => [Resources\LabRequests\LabRequestResource::class, fn () => Models\LabRequest::query(), 'created_at'],
            'opportunities' => [Resources\Sales\Opportunities\OpportunityResource::class, fn () => \App\Services\Sales\Sales::visible(Models\Sales\Opportunity::query()), 'created_at'],
            'applications' => [Resources\ProviderApplications\ProviderApplicationResource::class, fn () => Models\ProviderApplication::query(), 'created_at'],
            'reviews' => [Resources\Reviews\ReviewResource::class, fn () => Models\Review::query(), 'created_at'],
            'claims' => [Resources\Claims\ClaimResource::class, fn () => Models\Claim::query(), 'created_at'],
            'triage' => [Resources\TriageSubmissions\TriageSubmissionResource::class, fn () => Models\TriageSubmission::query(), 'created_at'],
            'patients' => [Resources\PatientProfiles\PatientProfileResource::class, fn () => Models\PatientProfile::query(), 'created_at'],
            'subscribers' => [Resources\NewsletterSubscribers\NewsletterSubscriberResource::class, fn () => Models\NewsletterSubscriber::query(), 'created_at'],
        ];
    }

    /** Top-bar icons, in order: [resource or page class, heroicon, label, tone]. */
    public static function topbar(): array
    {
        return [
            'rides' => [Resources\Rides\RideResource::class, 'heroicon-o-truck', 'New shuttle trips', 'blue'],
            'appointments' => [Resources\Appointments\AppointmentResource::class, 'heroicon-o-calendar-days', 'New appointments', 'blue'],
            'doctor_now' => [Resources\DoctorMatches\DoctorMatchRequestResource::class, 'heroicon-o-bolt', 'New doctor-now requests', 'red'],
            'orders' => [Resources\Orders\OrderResource::class, 'heroicon-o-shopping-bag', 'New pharmacy orders', 'amber'],
            'labs' => [Resources\LabRequests\LabRequestResource::class, 'heroicon-o-beaker', 'New lab requests', 'blue'],
            'opportunities' => [Resources\Sales\Opportunities\OpportunityResource::class, 'heroicon-o-briefcase', 'New opportunities', 'amber'],
            'leads' => [Resources\Crm\Leads\LeadResource::class, 'heroicon-o-funnel', 'Your leads not contacted yet', 'amber'],
            'approvals' => [Resources\Sales\Approvals\ApprovalResource::class, 'heroicon-o-scale', 'Discounts to approve', 'red'],
            'hr_approvals' => [\App\Filament\Pages\SelfService\Approvals::class, 'heroicon-o-check-badge', 'HR approvals waiting', 'red'],
            'tickets' => [Resources\SupportTickets\SupportTicketResource::class, 'heroicon-o-lifebuoy', 'Open support tickets', 'red'],
            'messages' => [Resources\ContactMessages\ContactMessageResource::class, 'heroicon-o-envelope', 'Unread website messages', 'blue'],
            'applications' => [Resources\ProviderApplications\ProviderApplicationResource::class, 'heroicon-o-identification', 'New provider applications', 'amber'],
        ];
    }

    public static function ready(): bool
    {
        static $ok = null;

        return $ok ??= (function () {
            try {
                return Schema::hasTable('user_attention_seen');
            } catch (\Throwable) {
                return false;
            }
        })();
    }

    /** Index URL path of a resource or page (null when the user can't open it). */
    public static function path(string $class): ?string
    {
        try {
            if (is_subclass_of($class, \Filament\Resources\Resource::class)) {
                if (! $class::canViewAny()) {
                    return null;
                }
                $url = $class::getUrl('index');
            } elseif (is_subclass_of($class, \Filament\Pages\Page::class)) {
                if (! $class::canAccess()) {
                    return null;
                }
                $url = $class::getUrl();
            } else {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return rtrim((string) parse_url($url, PHP_URL_PATH), '/');
    }

    /** Record that the user opened a list (called with the browser's current path). */
    public function markSeen(User $u, string $path): void
    {
        if (! self::ready()) {
            return;
        }
        $path = rtrim($path, '/');
        foreach (self::newDefs() as $key => [$resource]) {
            if (class_exists($resource) && self::path($resource) === $path) {
                DB::table('user_attention_seen')->updateOrInsert(['user_id' => $u->id, 'key' => $key], ['seen_at' => now()]);
                Cache::forget(self::cacheKey($u));
            }
        }
    }

    public static function cacheKey(User $u): string
    {
        return 'pa.attention.'.$u->id;
    }

    /** ['nav' => [path => ['count' => int, 'label' => string]], 'top' => [key => count]] */
    public function payload(User $u): array
    {
        return Cache::remember(self::cacheKey($u), self::TTL, fn () => $this->build($u));
    }

    private function build(User $u): array
    {
        $nav = [];
        // 1. Every menu item's own badge (pending approvals, unread messages, open tickets, …).
        $panel = Filament::getCurrentPanel();
        if ($panel) {
            foreach ($panel->getNavigation() as $group) {
                foreach ($group->getItems() as $item) {
                    /** @var NavigationItem $item */
                    $this->navItem($nav, $item);
                    foreach ($item->getChildItems() as $child) {
                        $this->navItem($nav, $child);
                    }
                }
            }
        }

        // 2. Lists without a badge: what is new since this person last opened them.
        $seen = self::ready() ? DB::table('user_attention_seen')->where('user_id', $u->id)->pluck('seen_at', 'key') : collect();
        $byKey = [];
        foreach (self::newDefs() as $key => [$resource, $query, $col]) {
            if (! class_exists($resource) || ! ($path = self::path($resource))) {
                continue;
            }
            if (isset($nav[$path]) && $nav[$path]['kind'] === 'badge') {
                $byKey[$key] = $nav[$path]['count'];

                continue;
            }
            try {
                $since = $seen[$key] ?? now()->subDays(self::DEFAULT_DAYS);
                /** @var Builder $q */
                $q = $query();
                $n = $q->where($col, '>', $since)->count();
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            $nav[$path] = ['count' => $n, 'kind' => 'new'];
            $byKey[$key] = $n;
        }

        $top = [];
        foreach (self::topbar() as $key => [$class]) {
            if (! class_exists($class) || ! ($path = self::path($class))) {
                continue;
            }
            $top[$key] = $byKey[$key] ?? ($nav[$path]['count'] ?? 0);
        }

        return ['nav' => array_map(fn ($v) => $v['count'], $nav), 'top' => $top, 'at' => now()->toIso8601String()];
    }

    private function navItem(array &$nav, NavigationItem $item): void
    {
        try {
            $badge = $item->getBadge();
            $url = $item->getUrl();
        } catch (\Throwable) {
            return;
        }
        if (! $url) {
            return;
        }
        $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');
        $n = is_numeric($badge) ? (int) $badge : 0;
        $nav[$path] = ['count' => $n, 'kind' => $badge === null && ! isset($nav[$path]) ? 'none' : 'badge'];
    }
}
