<?php

namespace App\Filament\Resources\Payroll\Leave\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Leave\LeaveRequestResource;
use App\Filament\Support\HrActions;
use App\Models\Accounting\Employee;
use App\Services\Hr\LeaveService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageLeaveRequests extends ManageRecords
{
    protected static string $resource = LeaveRequestResource::class;

    public function getSubheading(): ?string
    {
        return 'Requests from My workspace go to the person\'s manager (Employee → Reports to), or to HR when they have none. Unpaid leave is deducted in the payroll automatically.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('capture')->label('Capture leave')->icon('heroicon-o-plus')->modalWidth('2xl')
                ->modalDescription('For someone without a login, or leave already taken (e.g. sick leave phoned in).')
                ->schema(fn () => HrActions::leaveForm(null, true))
                ->action(function (array $data) {
                    $e = Employee::query()->findOrFail($data['employee_id']);
                    Acc::orHalt(fn () => app(LeaveService::class)->request($e, $data, Auth::user(), (bool) ($data['approve_now'] ?? false)),
                        ($data['approve_now'] ?? false) ? 'Leave recorded' : 'Leave request saved');
                }),
        ];
    }
}
