<?php

namespace App\Filament\Resources\Payroll\Employees\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Support\HrActions;
use App\Models\Hr\LeaveAdjustment;
use App\Models\Hr\LeaveType;
use App\Services\Hr\LeaveService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class LeaveRelationManager extends RelationManager
{
    protected static string $relationship = 'leaveRequests';

    protected static ?string $title = 'Leave';

    public function table(Table $table): Table
    {
        $e = $this->getOwnerRecord();

        return $table->defaultSort('start_date', 'desc')
            ->description(fn () => $this->balancesHtml())
            ->columns(HrActions::leaveColumns(false))
            ->headerActions([
                Action::make('capture')->label('Capture leave')->icon('heroicon-o-plus')->modalWidth('2xl')
                    ->schema(fn () => HrActions::leaveForm($e->id, true))
                    ->action(fn (array $data) => Acc::orHalt(fn () => app(LeaveService::class)->request($e, $data, Auth::user(), (bool) ($data['approve_now'] ?? false)), 'Leave saved')),
                Action::make('adjust')->label('Adjust balance')->icon('heroicon-o-adjustments-horizontal')->color('gray')
                    ->modalDescription('Opening balances when you start using the system, or corrections. Use a negative number to take days off.')
                    ->schema([Grid::make(2)->schema([
                        Select::make('leave_type_id')->label('Leave type')->options(fn () => LeaveType::query()->where('accrual', '!=', 'none')->orderBy('sort')->pluck('name', 'id'))->required(),
                        Select::make('kind')->options(LeaveAdjustment::KINDS)->default('opening')->required(),
                        TextInput::make('days')->numeric()->required()->helperText('+ adds days, − takes days off'),
                        DatePicker::make('date')->label('Effective')->required()->native(false)->default(now()->toDateString()),
                        TextInput::make('reason')->maxLength(255)->columnSpanFull(),
                    ])])
                    ->action(fn (array $data) => Acc::orHalt(fn () => app(LeaveService::class)->adjust($e, (int) $data['leave_type_id'], (float) $data['days'], $data['date'],
                        $data['kind'], $data['reason'] ?? null, Auth::user()), 'Balance adjusted')),
            ])
            ->recordActions(HrActions::leaveActions(hr: true));
    }

    private function balancesHtml(): HtmlString
    {
        $bits = app(LeaveService::class)->balances($this->getOwnerRecord())->filter(fn ($b) => $b['tracks'])
            ->map(fn ($b) => '<b>'.e($b['type']->name).':</b> '.LeaveService::fmt($b['available']).' days'.($b['pending'] > 0 ? ' ('.LeaveService::fmt($b['pending']).' pending)' : ''))
            ->implode(' &nbsp;·&nbsp; ');

        return new HtmlString($bits ?: 'No leave types with balances.');
    }
}
