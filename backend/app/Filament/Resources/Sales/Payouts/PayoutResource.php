<?php

namespace App\Filament\Resources\Sales\Payouts;

use App\Filament\Resources\Accounting\Bills\BillResource;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Sales\Payouts\Pages\ManagePayouts;
use App\Models\Sales\CommissionPayout;
use App\Services\Crm\Crm;
use App\Services\Sales\CommissionService;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Sales → Commission payouts: each month's payment to a rep (payroll) or an agent (supplier bill). */
class PayoutResource extends \Filament\Resources\Resource
{
    protected static ?string $model = CommissionPayout::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wallet';

    protected static string|UnitEnum|null $navigationGroup = Sales::GROUP;

    protected static ?string $navigationLabel = 'Commission payouts';

    protected static ?string $modelLabel = 'commission payout';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'sales/commission-payouts';

    public static function canViewAny(): bool
    {
        return Sales::can('manage') && CommissionService::ready();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'agent', 'bill'])->withCount('commissions'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->weight('bold')->searchable()->description(fn (CommissionPayout $r) => $r->created_at?->format('j M Y')),
                TextColumn::make('period')->label('Month')->date('F Y')->sortable(),
                TextColumn::make('payee')->label('Paid to')->state(fn (CommissionPayout $r) => $r->payeeLabel())->description(fn (CommissionPayout $r) => $r->agent ? 'Agent' : 'Staff'),
                TextColumn::make('method')->label('How')->formatStateUsing(fn ($state) => CommissionPayout::METHODS[$state] ?? $state)
                    ->description(fn (CommissionPayout $r) => $r->bill?->number)
                    ->url(fn (CommissionPayout $r) => $r->bill && Acc::can('view') ? BillResource::getUrl('index', ['tableSearch' => $r->bill->number]) : null),
                TextColumn::make('commissions_count')->label('Lines')->alignEnd(),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => Crm::money((float) $state))->alignEnd()->weight('bold'),
                TextColumn::make('state')->label('Status')->badge()->state(fn (CommissionPayout $r) => $r->stateLabel())
                    ->color(fn ($state) => match ($state) { 'Paid', 'Paid with salary' => 'success', 'Cancelled', 'Bill voided' => 'gray', default => 'warning' }),
            ])
            ->filters([
                SelectFilter::make('method')->label('How')->options(CommissionPayout::METHODS),
                SelectFilter::make('status')->options(['queued' => 'Active', 'cancelled' => 'Cancelled'])->default('queued'),
            ])
            ->recordActions([
                Action::make('cancel')->label('Cancel')->icon('heroicon-o-x-circle')->color('danger')->requiresConfirmation()
                    ->visible(fn (CommissionPayout $record) => $record->status !== 'cancelled' && Sales::can('setup') && ! in_array($record->stateLabel(), ['Paid', 'Part paid', 'Paid with salary'], true))
                    ->modalDescription('The salary line is taken out of the draft payroll, or the bill is voided. The commission goes back to "not paid out yet". Not possible once the payroll is finalised or the bill is paid.')
                    ->action(function (CommissionPayout $record) {
                        Acc::orHalt(fn () => app(CommissionService::class)->cancel($record, Auth::user()));
                        Notification::make()->title('Payout '.$record->number.' cancelled')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayouts::route('/')];
    }
}
