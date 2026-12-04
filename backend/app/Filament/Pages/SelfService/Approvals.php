<?php

namespace App\Filament\Pages\SelfService;

use App\Filament\Support\HrActions;
use App\Models\Hr\ChangeRequest;
use App\Models\Hr\ExpenseClaim;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\Timesheet;
use App\Services\Hr\EssAccess;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Approvals inbox: a manager sees their direct reports' leave, timesheets and expense claims; HR sees everyone's, plus
 * bank-detail changes. "Waiting" shows what needs a decision; "Recent" the last 60 days of decisions.
 */
class Approvals extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static string|UnitEnum|null $navigationGroup = SelfServicePage::GROUP;

    protected static ?string $navigationLabel = 'Approvals';

    protected static ?string $title = 'Approvals';

    protected static ?string $slug = 'me/approvals';

    protected static ?int $navigationSort = -40;

    protected string $view = 'filament.pages.self-service.table';

    #[Url]
    public string $tab = 'leave';

    #[Url]
    public bool $recent = false;

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return $u && $u->status === 'active' && EssAccess::isApprover($u);
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canAccess()) {
            return null;
        }
        $n = array_sum(self::pendingCounts());

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        if (! in_array($this->tab, $this->tabs(), true)) {
            $this->tab = 'leave';
        }
    }

    /** @return array<int, string> */
    private function tabs(): array
    {
        return EssAccess::isHr() ? ['leave', 'timesheets', 'claims', 'bank'] : ['leave', 'timesheets', 'claims'];
    }

    private static function scope(Builder $query): Builder
    {
        $ids = EssAccess::teamIds();
        $me = EssAccess::employee();

        return $query->when($ids !== null, fn ($q2) => $q2->whereIn('employee_id', $ids ?: [0]))
            // never your own (a super admin may approve their own only from the HR screens)
            ->when($me, fn ($q2) => $q2->where('employee_id', '!=', $me->id));
    }

    /** @return array<string, int> */
    public static function pendingCounts(): array
    {
        $counts = [
            'leave' => self::scope(LeaveRequest::query())->where('status', 'pending')->count(),
            'timesheets' => self::scope(Timesheet::query())->where('status', 'submitted')->count(),
            'claims' => self::scope(ExpenseClaim::query())->where('status', 'submitted')->count(),
        ];
        if (EssAccess::isHr()) {
            $counts['bank'] = self::scope(ChangeRequest::query())->where('status', 'pending')->count();
        }

        return $counts;
    }

    public function updatedTab(): void
    {
        $this->resetTable();
    }

    public function updatedRecent(): void
    {
        $this->resetTable();
    }

    public function intro(): ?Htmlable
    {
        $counts = self::pendingCounts();
        $labels = ['leave' => 'Leave', 'timesheets' => 'Timesheets', 'claims' => 'Expense claims', 'bank' => 'Bank details'];
        $btn = 'display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:999px;font-weight:700;font-size:13px;cursor:pointer;border:1px solid rgba(127,127,127,.25)';
        $html = '<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">';
        foreach ($this->tabs() as $t) {
            $active = $this->tab === $t;
            $html .= '<button type="button" wire:click="$set(\'tab\', \''.$t.'\')" style="'.$btn.';'.($active ? 'background:#D0211C;color:#fff;border-color:#D0211C' : '').'">'
                .$labels[$t].(($counts[$t] ?? 0) > 0 ? ' <span style="background:'.($active ? '#fff;color:#D0211C' : '#F2C200;color:#101012').';border-radius:999px;padding:0 7px;font-size:12px">'.$counts[$t].'</span>' : '').'</button>';
        }
        $html .= '<span style="flex:1"></span><button type="button" wire:click="$toggle(\'recent\')" style="'.$btn.'">'.($this->recent ? 'Show waiting' : 'Show recent decisions').'</button></div>';
        if (EssAccess::teamIds() !== null) {
            $html .= '<div style="font-size:12px;color:#6b7280;margin-top:6px">You see the requests of the people who report to you.</div>';
        }

        return new HtmlString($html);
    }

    public function table(Table $table): Table
    {
        $hr = EssAccess::isHr();
        $recent = $this->recent;
        $since = now()->subDays(60);

        return match ($this->tab) {
            'timesheets' => $table->query(fn () => self::scope(Timesheet::query())->with('employee')
                ->when($recent, fn ($q2) => $q2->whereIn('status', ['approved', 'rejected'])->where('decided_at', '>=', $since), fn ($q2) => $q2->where('status', 'submitted')))
                ->defaultSort('week_start', 'desc')->columns(HrActions::timesheetColumns())->recordActions(HrActions::timesheetActions($hr))
                ->emptyStateHeading($recent ? 'No recent decisions' : 'No timesheets waiting'),
            'claims' => $table->query(fn () => self::scope(ExpenseClaim::query())->with(['employee', 'payrollInput.run'])
                ->when($recent, fn ($q2) => $q2->whereIn('status', ['approved', 'declined', 'paid'])->where('decided_at', '>=', $since), fn ($q2) => $q2->where('status', 'submitted')))
                ->defaultSort('submitted_at', 'desc')->columns(HrActions::claimColumns())->recordActions(HrActions::claimActions($hr))
                ->emptyStateHeading($recent ? 'No recent decisions' : 'No claims waiting'),
            'bank' => $table->query(fn () => self::scope(ChangeRequest::query())->with('employee')
                ->when($recent, fn ($q2) => $q2->whereIn('status', ['approved', 'declined'])->where('decided_at', '>=', $since), fn ($q2) => $q2->where('status', 'pending')))
                ->defaultSort('created_at', 'desc')->columns(HrActions::changeColumns())->recordActions(HrActions::changeActions())
                ->emptyStateHeading($recent ? 'No recent decisions' : 'No bank changes waiting'),
            default => $table->query(fn () => self::scope(LeaveRequest::query())->with(['employee.department', 'type', 'decider'])
                ->when($recent, fn ($q2) => $q2->whereIn('status', ['approved', 'declined', 'cancelled'])->where('decided_at', '>=', $since), fn ($q2) => $q2->where('status', 'pending')))
                ->defaultSort('start_date')->columns(HrActions::leaveColumns())->recordActions(HrActions::leaveActions(hr: $hr))
                ->emptyStateHeading($recent ? 'No recent decisions' : 'No leave waiting'),
        };
    }
}
