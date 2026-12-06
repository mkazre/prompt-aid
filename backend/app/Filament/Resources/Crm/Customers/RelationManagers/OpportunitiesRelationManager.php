<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Sales\Opportunities\OpportunityResource;
use App\Models\Sales\Opportunity;
use App\Services\Crm\Crm;
use App\Services\Sales\Sales;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Sales deals with this customer (reps see their own). */
class OpportunitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'opportunities';

    protected static ?string $title = 'Opportunities';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Sales::can('view');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => Sales::visible($query)->with(['stage', 'owner']))
            ->defaultSort('close_date', 'desc')
            ->columns([
                TextColumn::make('number')->label('No.')->weight('bold'),
                TextColumn::make('name')->label('Opportunity')->wrap(),
                TextColumn::make('stage.name')->label('Stage')->badge()->color(fn (Opportunity $r) => OpportunityResource::STATUS_COLORS[$r->status] ?? 'gray'),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => Crm::money($state))->alignEnd(),
                TextColumn::make('close_date')->label('Close')->date('j M Y')->color(fn (Opportunity $r) => $r->isOverdue() ? 'danger' : null),
                TextColumn::make('owner.name')->label('Owner'),
            ])
            ->headerActions([Action::make('new')->label('New opportunity')->icon('heroicon-o-plus')->visible(fn () => Sales::can('view'))
                ->url(fn () => OpportunityResource::getUrl('create', ['customer' => $this->getOwnerRecord()->id]))])
            ->recordActions([Action::make('open')->label('Open')->icon('heroicon-o-arrow-right')
                ->url(fn (Opportunity $record) => OpportunityResource::getUrl('edit', ['record' => $record]))]);
    }
}
