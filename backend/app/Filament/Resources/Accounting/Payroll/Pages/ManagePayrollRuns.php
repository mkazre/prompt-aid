<?php

namespace App\Filament\Resources\Accounting\Payroll\Pages;

use App\Filament\Resources\Accounting\Payroll\PayrollRunResource;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Services\Accounting\PayrollService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;

class ManagePayrollRuns extends ManageRecords
{
    protected static string $resource = PayrollRunResource::class;

    public function getSubheading(): ?string
    {
        return 'Monthly payroll with PAYE (SARS annualisation), UIF and SDL. Calculate a draft, check the payslips, then finalise to post it to the books.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')->label('Run payroll')->icon('heroicon-o-calculator')
                ->visible(fn () => Acc::can('payroll'))
                ->schema([
                    TextInput::make('period')->label('Month (YYYY-MM)')->required()->default(now()->format('Y-m'))->regex('/^\d{4}-(0[1-9]|1[0-2])$/'),
                    DatePicker::make('pay_date')->required()->default(now()->day(min(25, now()->daysInMonth))->toDateString())->native(false),
                ])
                ->action(fn (array $data) => Acc::orHalt(fn () => app(PayrollService::class)->calculate($data['period'], $data['pay_date']), 'Draft payroll calculated')),
        ];
    }
}
