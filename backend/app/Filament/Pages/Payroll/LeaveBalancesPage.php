<?php

namespace App\Filament\Pages\Payroll;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Services\Hr\LeaveService;
use App\Services\Payroll\PayrollCompliance;
use BackedEnum;
use Filament\Actions\Action;
use Livewire\Attributes\Url;
use UnitEnum;

/** Staff → Payroll & HR → Leave balances: everyone's balances and the leave-pay liability (what is owed if paid out today). */
class LeaveBalancesPage extends PayrollPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_GROUP;

    protected static ?string $navigationLabel = 'Leave balances';

    protected static ?string $title = 'Leave balances & liability';

    protected static ?string $slug = 'payroll/leave-balances';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.payroll.leave-balances';

    #[Url]
    public string $asAt = '';

    protected function boot2(): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->asAt)) {
            $this->asAt = now()->toDateString();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Download (Excel / CSV)')->icon('heroicon-o-arrow-down-tray')->action(function () {
                $d = app(LeaveService::class)->liability($this->asAt);
                $head = array_merge(['Employee no.', 'Employee'], $d['types']->pluck('name')->all(), ['Days to pay out', 'Daily rate', 'Liability']);
                $rows = array_map(fn ($r) => array_merge([$r['employee']->employee_number, $r['employee']->name], array_values($r['balances']),
                    [$r['payout_days'], $r['daily_rate'], $r['value']]), $d['rows']);

                return $this->download(PayrollCompliance::csv($head, $rows), 'leave-balances-'.$this->asAt.'.csv');
            }),
        ];
    }

    protected function getViewData(): array
    {
        return ['d' => app(LeaveService::class)->liability($this->asAt)];
    }
}
