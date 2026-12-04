<?php

namespace App\Filament\Resources\Payroll\Loans\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Loans\LoanResource;
use App\Models\Accounting\Employee;
use App\Services\Payroll\LoanService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageLoans extends ManageRecords
{
    protected static string $resource = LoanResource::class;

    public function getSubheading(): ?string
    {
        return 'Staff loans and salary advances. The instalment comes off every payslip until the balance is nil; interest-free loans above R3 000 add the SARS low-interest fringe benefit automatically.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issue')->label('New loan / advance')->icon('heroicon-o-plus')->modalWidth('3xl')
                ->schema(LoanResource::issueForm())
                ->action(fn (array $data) => Acc::orHalt(fn () => app(LoanService::class)->issue(Employee::query()->findOrFail($data['employee_id']), $data, Auth::user()), 'Loan recorded')),
        ];
    }
}
