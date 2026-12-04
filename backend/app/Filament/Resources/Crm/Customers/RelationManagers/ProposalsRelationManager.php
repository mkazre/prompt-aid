<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Crm\Proposals\ProposalResource;
use App\Models\Crm\Proposal;
use App\Services\Crm\Crm;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProposalsRelationManager extends RelationManager
{
    protected static string $relationship = 'proposals';

    protected static ?string $title = 'Proposals';

    public function table(Table $table): Table
    {
        return $table->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('number')->label('No.')->weight('bold'),
                TextColumn::make('subject')->wrap(),
                TextColumn::make('date')->date('j M Y'),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Proposal::STATUSES[$state] ?? $state)->color(fn ($state) => Proposal::COLORS[$state] ?? 'gray'),
                TextColumn::make('total')->formatStateUsing(fn ($state) => Crm::money($state))->alignEnd(),
            ])
            ->headerActions([Action::make('new')->label('New proposal')->icon('heroicon-o-plus')->visible(fn () => Crm::can('manage'))
                ->url(fn () => ProposalResource::getUrl('create', ['customer' => $this->getOwnerRecord()->id]))])
            ->recordActions([Action::make('open')->label('Open')->icon('heroicon-o-arrow-right')->url(fn (Proposal $record) => ProposalResource::getUrl('edit', ['record' => $record]))]);
    }
}
