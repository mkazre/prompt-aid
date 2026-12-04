<?php

namespace App\Filament\Pages\Payroll;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Services\Payroll\PayrollCompliance;
use BackedEnum;
use Filament\Actions\Action;
use Livewire\Attributes\Url;
use UnitEnum;

class CoidaPage extends PayrollPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lifebuoy';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_COMPLIANCE_GROUP;

    protected static ?string $navigationLabel = 'COIDA return of earnings';

    protected static ?string $title = 'COIDA — return of earnings';

    protected static ?string $slug = 'payroll/coida';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.payroll.coida';

    #[Url]
    public string $year = '';

    protected function boot2(): void
    {
        $years = app(PayrollCompliance::class)->taxYears();
        if (! isset($years[$this->year])) {
            $this->year = (string) (array_key_first($years) ?? '');
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Download (Excel / CSV)')->icon('heroicon-o-arrow-down-tray')->action(function () {
                $d = app(PayrollCompliance::class)->coida($this->year);
                $rows = array_map(fn ($r) => [$r['employee']->employee_number, $r['employee']->name, $r['employee']->id_number, $r['months'], $r['earnings'], $r['capped']], $d['rows']);

                return $this->download(PayrollCompliance::csv(['Employee no.', 'Employee', 'ID number', 'Pay periods', 'Earnings', 'Assessable (capped)'], $rows), 'COIDA-ROE-'.str_replace('/', '-', $this->year).'.csv');
            }),
        ];
    }

    protected function getViewData(): array
    {
        return ['d' => $this->year ? app(PayrollCompliance::class)->coida($this->year) : ['rows' => [], 'total' => 0, 'capped_total' => 0, 'ceiling' => null, 'employees' => 0],
            'years' => app(PayrollCompliance::class)->taxYears()];
    }
}
