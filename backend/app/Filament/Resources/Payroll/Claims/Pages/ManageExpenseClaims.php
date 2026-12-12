<?php

namespace App\Filament\Resources\Payroll\Claims\Pages;

use App\Filament\Pages\SelfService\MyClaims;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Claims\ExpenseClaimResource;
use App\Models\Accounting\Employee;
use App\Services\Hr\ExpenseClaimService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;

class ManageExpenseClaims extends ManageRecords
{
    protected static string $resource = ExpenseClaimResource::class;

    public function getSubheading(): ?string
    {
        return 'Approving books the expense (and VAT input) against 2370 Employee expense claims payable; it is cleared by the payroll or by a bank payment. Claims are not taxed and not on the IRP5.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('new')->label('Capture a claim')->icon('heroicon-o-plus')->modalWidth('5xl')
                ->schema(fn () => [
                    Select::make('employee_id')->label('Employee')->required()->searchable()
                        ->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')),
                    ...MyClaims::claimForm(false),
                ])
                ->action(fn (array $data) => Acc::orHalt(fn () => app(ExpenseClaimService::class)->submit(
                    app(ExpenseClaimService::class)->save(Employee::query()->findOrFail($data['employee_id']), $data)), 'Claim captured — approve it from the list')),
        ];
    }
}
