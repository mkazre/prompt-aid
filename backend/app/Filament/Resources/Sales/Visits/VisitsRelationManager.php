<?php

namespace App\Filament\Resources\Sales\Visits;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Contact;
use App\Models\Sales\Opportunity;
use App\Models\Sales\Visit;
use App\Services\Sales\Sales;
use App\Services\Sales\VisitService;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Field visits tab on a customer or an opportunity. */
class VisitsRelationManager extends RelationManager
{
    protected static string $relationship = 'visits';

    protected static ?string $title = 'Visits';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Sales::can('view');
    }

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();
        [$customerId, $oppId] = $owner instanceof Opportunity ? [$owner->contact_id, $owner->id] : [$owner->id, null];

        return $table->modifyQueryUsing(fn (Builder $query) => VisitService::visible($query->with(['user', 'opportunity'])))
            ->defaultSort('planned_at', 'desc')
            ->columns([
                TextColumn::make('planned_at')->label('When')->dateTime('D j M Y, H:i')->sortable(),
                TextColumn::make('purpose')->wrap()->description(fn (Visit $r) => $owner instanceof Contact && $r->opportunity ? $r->opportunity->label() : null),
                TextColumn::make('user.name')->label('Rep'),
                TextColumn::make('status')->badge()->state(fn (Visit $r) => VisitResource::statusBadge($r))->color(fn (Visit $r) => Visit::STATUS_COLORS[$r->displayStatus()] ?? 'gray'),
                TextColumn::make('outcome')->formatStateUsing(fn ($state) => Visit::OUTCOMES[$state] ?? $state)->placeholder('—')
                    ->description(fn (Visit $r) => $r->off_site ? 'Checked in '.number_format((int) $r->check_in_distance).' m away' : null),
            ])
            ->headerActions([
                Action::make('plan')->label('Plan a visit')->icon('heroicon-o-map-pin')->modalWidth('2xl')
                    ->visible(fn () => Sales::can('view') && (! $owner instanceof Opportunity || Sales::mayEdit($owner)))
                    ->schema(VisitResource::planFields($customerId, $oppId))
                    ->action(fn (array $data) => Acc::orHalt(fn () => app(VisitService::class)->save(new Visit,
                        ['contact_id' => $customerId, 'opportunity_id' => $oppId ?? ($data['opportunity_id'] ?? null)] + $data, Auth::user()), 'Visit planned')),
            ])
            ->recordActions([VisitResource::cancelAction()]);
    }
}
