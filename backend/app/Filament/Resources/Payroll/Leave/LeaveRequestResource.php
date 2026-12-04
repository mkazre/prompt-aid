<?php

namespace App\Filament\Resources\Payroll\Leave;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Leave\Pages\ManageLeaveRequests;
use App\Filament\Support\HrActions;
use App\Models\Accounting\Employee;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\LeaveType;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → Payroll & HR → Leave: everyone's leave requests (HR view), capture leave for staff, approve / cancel. */
class LeaveRequestResource extends Resource
{
    protected static ?string $model = LeaveRequest::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sun';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_GROUP;

    protected static ?string $navigationLabel = 'Leave';

    protected static ?string $modelLabel = 'leave request';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'payroll/leave';

    public static function canViewAny(): bool
    {
        return Acc::can('hr');
    }

    public static function canCreate(): bool
    {
        return false; // captured through the "Capture leave" action (balance rules)
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }
        $n = LeaveRequest::query()->where('status', 'pending')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['employee.department', 'type', 'decider']))
            ->defaultSort('start_date', 'desc')
            ->columns(HrActions::leaveColumns())
            ->filters([
                SelectFilter::make('status')->options(LeaveRequest::STATUSES),
                SelectFilter::make('leave_type_id')->label('Type')->options(fn () => LeaveType::options(false)),
                SelectFilter::make('employee_id')->label('Employee')->options(fn () => Employee::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                Filter::make('upcoming')->label('Today and later')->query(fn (Builder $query) => $query->whereDate('end_date', '>=', now()->toDateString())),
            ])
            ->recordActions(HrActions::leaveActions(hr: true));
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeaveRequests::route('/')];
    }
}
