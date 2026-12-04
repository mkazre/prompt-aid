<?php

namespace App\Filament\Pages\SelfService;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Support\HrActions;
use App\Models\Hr\LeaveRequest;
use App\Services\Hr\LeaveService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/** My workspace → Leave: balances, apply, cancel. */
class MyLeave extends SelfServicePage implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sun';

    protected static ?string $navigationLabel = 'Leave';

    protected static ?string $title = 'My leave';

    protected static ?string $slug = 'me/leave';

    protected static ?int $navigationSort = -80;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('apply')->label('Apply for leave')->icon('heroicon-o-plus')->modalWidth('2xl')
                ->schema(fn () => HrActions::leaveForm($this->me()->id))
                ->action(function (array $data) {
                    Acc::orHalt(fn () => app(LeaveService::class)->request($this->me(), $data, Auth::user()), 'Leave request sent for approval');
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->query(fn () => LeaveRequest::query()->where('employee_id', $this->me()->id)->with(['type', 'decider']))
            ->defaultSort('start_date', 'desc')
            ->columns(HrActions::leaveColumns(false))
            ->recordActions(HrActions::leaveActions(self: true))
            ->emptyStateHeading('No leave yet')->emptyStateDescription('Use "Apply for leave" to send a request to your manager.');
    }

    public function intro(): ?Htmlable
    {
        $cards = app(LeaveService::class)->balances($this->me())->filter(fn ($b) => $b['tracks'])->map(function ($b) {
            $color = $b['type']->color ?: '#1F4E7A';
            $sub = 'Cycle '.$b['cycle_start']->format('j M Y').' – '.$b['cycle_end']->format('j M Y');
            $bits = array_filter([$b['taken'] > 0 ? LeaveService::fmt($b['taken']).' taken' : null, $b['pending'] > 0 ? LeaveService::fmt($b['pending']).' awaiting approval' : null,
                $b['carried'] > 0 ? LeaveService::fmt($b['carried']).' carried over' : null]);

            return '<div style="border:1px solid rgba(127,127,127,.18);border-left:4px solid '.e($color).';border-radius:14px;padding:12px 16px">'
                .'<div style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6b7280">'.e($b['type']->name).'</div>'
                .'<div style="font-size:24px;font-weight:800;margin-top:2px">'.LeaveService::fmt($b['available']).' <span style="font-size:13px;font-weight:600;color:#6b7280">days</span></div>'
                .'<div style="font-size:12px;color:#6b7280">'.e(implode(' · ', $bits) ?: $sub).'</div></div>';
        })->implode('');

        return new HtmlString('<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px">'.$cards.'</div>');
    }
}
