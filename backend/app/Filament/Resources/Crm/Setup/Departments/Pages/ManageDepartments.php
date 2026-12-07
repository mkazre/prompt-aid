<?php

namespace App\Filament\Resources\Crm\Setup\Departments\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Setup\Departments\DepartmentResource;
use App\Models\Crm\Department;
use App\Services\Crm\DepartmentService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageDepartments extends ManageRecords
{
    protected static string $resource = DepartmentResource::class;

    public function getSubheading(): ?string
    {
        return 'Each department has its own workspace, pipeline and officers. New leads go to the department for their type of business; escalations go to its head.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New department')->modalWidth('3xl')
            ->using(fn (array $data) => Acc::orHalt(fn () => app(DepartmentService::class)->save(new Department, $data, Auth::user())))];
    }
}
