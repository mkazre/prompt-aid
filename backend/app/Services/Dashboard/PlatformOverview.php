<?php

namespace App\Services\Dashboard;

use App\Models\Order;
use App\Models\PaymentIntent;
use App\Models\Ride;
use App\Models\RideCharge;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The business overview on the super admin's main dashboard: 12-month trends (revenue,
 * activity, new patients), this month's mix, and the counts on the shortcut cards.
 * Revenue uses the same four sources as the command centre so nothing is counted twice.
 * Cached for five minutes.
 */
class PlatformOverview
{
    public const CACHE_KEY = 'pa.dashboard.overview';

    public function get(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::CACHE_KEY);
        }

        return Cache::remember(self::CACHE_KEY, now()->addMinutes(5), fn () => $this->build());
    }

    public function build(): array
    {
        $months = [];
        $start = now()->startOfMonth()->subMonths(11);
        for ($i = 0; $i < 12; $i++) {
            $m = $start->copy()->addMonths($i);
            $months[] = ['from' => $m, 'to' => $m->copy()->addMonth(), 'label' => $m->format('M'), 'title' => $m->format('F Y')];
        }

        $revenueSources = $this->revenueSources();
        $revenue = [];
        $byService = [];
        foreach ($revenueSources as $key => [$label, $q, $col, $amt]) {
            $byService[$key] = ['label' => $label, 'values' => []];
            foreach ($months as $i => $m) {
                $v = $q ? (float) rescue(fn () => (clone $q)->where($col, '>=', $m['from'])->where($col, '<', $m['to'])->sum($amt), 0, false) : 0.0;
                $byService[$key]['values'][$i] = round($v, 2);
                $revenue[$i] = ($revenue[$i] ?? 0) + $v;
            }
        }

        $count = function (string $table, string $col, array $where = []) use ($months): array {
            if (! Schema::hasTable($table)) {
                return array_fill(0, 12, 0);
            }

            return array_map(fn ($m) => (int) rescue(function () use ($table, $col, $where, $m) {
                $q = DB::table($table)->where($col, '>=', $m['from'])->where($col, '<', $m['to']);
                foreach ($where as $w) {
                    $q->where(...$w);
                }

                return $q->count();
            }, 0, false), $months);
        };

        $appointments = $count('appointments', 'created_at');
        $rides = $count('rides', 'created_at');
        $orders = $count('orders', 'created_at');
        $patients = $count('users', 'created_at', [['role', '=', User::ROLE_PATIENT]]);

        $monthFrom = $months[11]['from'];
        $apptStatus = Schema::hasTable('appointments')
            ? DB::table('appointments')->where('created_at', '>=', $monthFrom)->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all()
            : [];

        $delta = fn (array $s) => $s[10] > 0 ? round(($s[11] - $s[10]) / $s[10] * 100, 1) : null;

        return [
            'labels' => array_column($months, 'label'),
            'titles' => array_column($months, 'title'),
            'revenue' => array_map(fn ($v) => round($v, 2), $revenue),
            'by_service' => $byService,
            'appointments' => $appointments,
            'rides' => $rides,
            'orders' => $orders,
            'patients' => $patients,
            'appointment_status' => $apptStatus,
            'deltas' => [
                'revenue' => $delta($revenue), 'appointments' => $delta($appointments),
                'rides' => $delta($rides), 'patients' => $delta($patients),
            ],
            'counts' => $this->counts(),
            'built_at' => now()->toIso8601String(),
        ];
    }

    /** key => [label, query|null, date column, amount column] */
    protected function revenueSources(): array
    {
        $t = fn (string $table) => Schema::hasTable($table) ? DB::table($table) : null;

        return [
            'consults' => ['Consults & visits', $t('payments')?->where('status', 'success'), 'created_at', 'amount'],
            'pharmacy' => ['Pharmacy', $t('orders')?->where('payment_status', 'paid')->where('status', '!=', Order::STATUS_CANCELLED), 'created_at', 'total'],
            'shuttle' => ['Shuttle', $t('ride_charges')?->where('status', RideCharge::STATUS_PAID), 'updated_at', 'amount'],
            'subscriptions' => ['Subscriptions', $t('payment_intents')?->where('status', PaymentIntent::STATUS_PAID)->where('payable_type', \App\Models\Subscription::class), 'paid_at', 'amount'],
        ];
    }

    /** Numbers on the shortcut cards. */
    protected function counts(): array
    {
        $today = Carbon::today();
        $c = fn (callable $f) => (int) rescue($f, 0, false);
        $has = fn (string $t) => Schema::hasTable($t);

        return [
            'appointments_today' => $has('appointments') ? $c(fn () => DB::table('appointments')->whereDate('date', $today)->whereNotIn('status', ['cancelled', 'no_show'])->count()) : 0,
            'rides_active' => $has('rides') ? $c(fn () => DB::table('rides')->whereIn('status', [Ride::STATUS_REQUESTED, Ride::STATUS_ACCEPTED, Ride::STATUS_DRIVER_ENROUTE, Ride::STATUS_ARRIVED, Ride::STATUS_IN_PROGRESS])->count()) : 0,
            'orders_open' => $has('orders') ? $c(fn () => DB::table('orders')->whereNotIn('status', [Order::STATUS_CANCELLED, 'delivered', 'completed', 'collected'])->count()) : 0,
            'claims_open' => $has('claims') ? $c(fn () => DB::table('claims')->whereIn('status', ['draft', 'submitted'])->count()) : 0,
            'tickets_open' => $has('support_tickets') ? $c(fn () => DB::table('support_tickets')->where('status', 'open')->count()) : 0,
            'deals_open' => $has('sales_opportunities') ? $c(fn () => DB::table('sales_opportunities')->where('status', 'open')->count()) : 0,
            'leads_open' => $has('crm_leads') ? $c(fn () => DB::table('crm_leads')->whereNull('converted_at')->where('is_lost', false)->count()) : 0,
            'employees' => $has('acc_employees') ? $c(fn () => DB::table('acc_employees')->count()) : 0,
            'patients' => $c(fn () => DB::table('users')->where('role', User::ROLE_PATIENT)->count()),
            'pages' => $has('pages') ? $c(fn () => DB::table('pages')->count()) : 0,
        ];
    }
}
