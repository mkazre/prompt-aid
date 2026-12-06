<?php

namespace App\Filament\Resources\Sales\Commissions;

use App\Filament\Resources\Sales\Commissions\Pages\ManageCommissions;
use App\Filament\Resources\Sales\Opportunities\OpportunityResource;
use App\Models\Sales\Agent;
use App\Models\Sales\Commission;
use App\Models\Sales\Opportunity;
use App\Services\Crm\Crm;
use App\Services\Sales\CommissionService;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Sales → Commissions: every earning (and reversal) from payments on won deals. Reps see their own. */
class CommissionResource extends \Filament\Resources\Resource
{
    protected static ?string $model = Commission::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|UnitEnum|null $navigationGroup = Sales::GROUP;

    protected static ?string $navigationLabel = 'Commissions';

    protected static ?string $modelLabel = 'commission';

    protected static ?int $navigationSort = 9;

    protected static ?string $slug = 'sales/commissions';

    public static function canViewAny(): bool
    {
        return Sales::can('view') && CommissionService::ready();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery();

        return Sales::can('manage') ? $q : $q->where('user_id', Auth::id())->whereNull('agent_id');
    }

    public static function table(Table $table): Table
    {
        $month = fn () => collect(range(0, 23))->mapWithKeys(function ($i) {
            $m = now()->startOfMonth()->subMonths($i);

            return [$m->format('Y-m') => $m->format('F Y')];
        })->all();

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'agent', 'opportunity.customer', 'invoice', 'payout']))
            ->defaultSort('earned_on', 'desc')
            ->columns([
                TextColumn::make('earned_on')->label('Earned')->date('j M Y')->sortable(),
                TextColumn::make('payee')->label('Who')->state(fn (Commission $r) => $r->agent ? $r->agent->name : $r->user?->name)
                    ->description(fn (Commission $r) => $r->agent ? 'Agent' : null)->visible(fn () => Sales::can('manage')),
                TextColumn::make('opportunity.name')->label('Deal')->limit(40)
                    ->description(fn (Commission $r) => trim(($r->opportunity?->number ?? '').' · '.($r->opportunity?->customer?->name ?? ''), ' ·'))
                    ->url(fn (Commission $r) => $r->opportunity && Sales::mayEdit($r->opportunity) ? OpportunityResource::getUrl('edit', ['record' => $r->opportunity_id]) : null),
                TextColumn::make('invoice.number')->label('Invoice')->placeholder('—'),
                TextColumn::make('base')->label('Paid excl. VAT')->formatStateUsing(fn ($state) => Crm::money((float) $state))->alignEnd(),
                TextColumn::make('rate')->label('Rate')->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 3), '0'), '.').'%')->alignEnd()
                    ->tooltip(fn (Commission $r) => $r->note),
                TextColumn::make('amount')->label('Commission')->formatStateUsing(fn ($state) => Crm::money((float) $state))->alignEnd()->weight('bold')
                    ->color(fn ($state) => (float) $state < 0 ? 'danger' : null)->summarize(\Filament\Tables\Columns\Summarizers\Sum::make()->label('Total')->formatStateUsing(fn ($state) => Crm::money((float) $state))),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Commission::STATUSES[$state] ?? $state)->color(fn ($state) => Commission::STATUS_COLORS[$state] ?? 'gray')
                    ->description(fn (Commission $r) => $r->payout?->number),
            ])
            ->filters([
                SelectFilter::make('month')->label('Month earned')->options($month)
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereBetween('earned_on', [$data['value'].'-01', \Carbon\Carbon::parse($data['value'].'-01')->endOfMonth()->toDateString()]) : $query),
                SelectFilter::make('status')->options(Commission::STATUSES),
                SelectFilter::make('user_id')->label('Rep')->options(fn () => Sales::repOptions())->visible(fn () => Sales::can('manage'))
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->where('user_id', $data['value'])->whereNull('agent_id') : $query),
                SelectFilter::make('agent_id')->label('Agent')->options(fn () => Agent::query()->orderBy('name')->pluck('name', 'id')->all())->visible(fn () => Sales::can('manage')),
                SelectFilter::make('deal_type')->label('Deal type')->options(Opportunity::TYPES),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCommissions::route('/')];
    }
}
