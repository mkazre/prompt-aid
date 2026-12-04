<?php

namespace App\Filament\Pages\SelfService;

use App\Models\Accounting\Payslip;
use App\Models\Hr\ExpenseClaim;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\Timesheet;
use App\Services\Hr\EssAccess;
use App\Services\Hr\LeaveService;
use App\Services\Hr\PublicHolidays;
use BackedEnum;

/** Staff → My workspace: the employee's own overview (leave balances, latest payslip, things waiting). */
class MyWorkspace extends SelfServicePage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home-modern';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?string $title = 'My workspace';

    protected static ?string $slug = 'me';

    protected static ?int $navigationSort = -100;

    protected string $view = 'filament.pages.self-service.workspace';

    /** Things waiting for this person in the HR pages (only pages they can open). */
    public static function todoList(): array
    {
        $rows = [];
        foreach ([[MyTasks::class, fn () => (int) MyTasks::getNavigationBadge(), 'onboarding task(s) to do'],
            [MyPerformance::class, fn () => MyPerformance::todo(), 'performance review(s) waiting for you'],
            [MyTeam::class, fn () => (int) MyTeam::getNavigationBadge(), 'team item(s): reviews, interviews or applicants'],
            [MyHrMatters::class, fn () => (int) MyHrMatters::getNavigationBadge(), 'HR letter(s) to acknowledge']] as [$cls, $count, $label]) {
            if ($cls::canAccess() && ($n = $count()) > 0) {
                $rows[] = ['url' => $cls::getUrl(), 'n' => $n, 'label' => $label];
            }
        }

        return $rows;
    }

    protected function getViewData(): array
    {
        $e = $this->me();
        $svc = app(LeaveService::class);
        $holidays = collect(PublicHolidays::between(now(), now()->addMonths(3)))->take(3);

        return [
            'e' => $e,
            'balances' => $svc->balances($e)->filter(fn ($b) => $b['tracks']),
            'lastSlip' => Payslip::query()->where('employee_id', $e->id)->whereHas('run', fn ($query) => $query->where('status', 'finalised'))
                ->with('run')->get()->sortByDesc(fn ($p) => $p->run->pay_date)->first(),
            'upcoming' => LeaveRequest::query()->with('type')->where('employee_id', $e->id)->whereIn('status', ['pending', 'approved'])
                ->whereDate('end_date', '>=', now()->toDateString())->orderBy('start_date')->limit(4)->get(),
            'sheetsOpen' => Timesheet::query()->where('employee_id', $e->id)->whereIn('status', ['draft', 'rejected'])->count(),
            'claimsOpen' => ExpenseClaim::query()->where('employee_id', $e->id)->whereIn('status', ['draft', 'submitted', 'approved', 'declined'])->count(),
            'approvals' => EssAccess::isApprover() ? Approvals::pendingCounts() : null,
            'holidays' => $holidays,
            'manager' => $e->manager,
            'todo' => self::todoList(),
        ];
    }
}
