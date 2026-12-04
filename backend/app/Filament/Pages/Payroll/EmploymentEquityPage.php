<?php

namespace App\Filament\Pages\Payroll;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Services\Payroll\PayrollCompliance;
use BackedEnum;
use Filament\Actions\Action;
use Livewire\Attributes\Url;
use UnitEnum;

class EmploymentEquityPage extends PayrollPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_COMPLIANCE_GROUP;

    protected static ?string $navigationLabel = 'Employment equity & WSP';

    protected static ?string $title = 'Employment equity (EEA2 / EEA4) & Workplace Skills Plan';

    protected static ?string $slug = 'payroll/employment-equity';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.payroll.equity';

    #[Url]
    public string $asAt = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    protected function boot2(): void
    {
        // EE reporting period: 1 October – 30 September.
        $end = now()->month >= 10 ? now()->setDate(now()->year, 9, 30) : now()->setDate(now()->year - 1, 9, 30);
        $this->asAt = $this->asAt ?: $end->toDateString();
        $this->to = $this->to ?: $end->toDateString();
        $this->from = $this->from ?: $end->copy()->subYear()->addDay()->toDateString();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Download (Excel / CSV)')->icon('heroicon-o-arrow-down-tray')->action(function () {
                $d = app(PayrollCompliance::class)->equity($this->asAt, $this->from, $this->to);
                $rows = [];
                foreach (['profile' => 'EEA2 workforce profile', 'disabled' => 'EEA2 people with disabilities', 'income' => 'EEA4 remuneration'] as $key => $title) {
                    foreach ($d['levels'] as $lvl => $label) {
                        $r = $d[$key][$lvl];
                        $rows[] = [$title, $label, ...array_values($r['male']), ...array_values($r['female']), $r['foreign_male'], $r['foreign_female'], $r['total']];
                    }
                }
                $header = ['Table', 'Occupational level', 'Male A', 'Male C', 'Male I', 'Male W', 'Female A', 'Female C', 'Female I', 'Female W', 'Foreign male', 'Foreign female', 'Total'];

                return $this->download(PayrollCompliance::csv($header, $rows), 'employment-equity-'.$this->asAt.'.csv');
            }),
        ];
    }

    protected function getViewData(): array
    {
        return ['d' => app(PayrollCompliance::class)->equity($this->asAt ?: now()->toDateString(), $this->from ?: now()->subYear()->toDateString(), $this->to ?: now()->toDateString())];
    }
}
