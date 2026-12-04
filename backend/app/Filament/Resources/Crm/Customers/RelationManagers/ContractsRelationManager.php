<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Crm\Contracts\ContractResource;
use App\Models\Crm\Contract;
use App\Services\Crm\Crm;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ContractsRelationManager extends RelationManager
{
    protected static string $relationship = 'contracts';

    protected static ?string $title = 'Contracts';

    public function table(Table $table): Table
    {
        return $table->defaultSort('start_date', 'desc')->modifyQueryUsing(fn ($query) => $query->with('type'))
            ->columns([
                TextColumn::make('number')->label('No.')->weight('bold'),
                TextColumn::make('subject')->wrap()->description(fn (Contract $r) => $r->type?->name),
                TextColumn::make('start_date')->label('From')->date('j M Y'),
                TextColumn::make('end_date')->label('To')->date('j M Y')->placeholder('Open-ended'),
                TextColumn::make('status')->label('State')->badge()->formatStateUsing(fn ($state, Contract $r) => Contract::STATES[$r->state()])->color(fn ($state, Contract $r) => Contract::STATE_COLORS[$r->state()]),
                TextColumn::make('value')->formatStateUsing(fn ($state) => $state !== null ? Crm::money($state) : '—')->alignEnd(),
            ])
            ->headerActions([Action::make('new')->label('New contract')->icon('heroicon-o-plus')->visible(fn () => Crm::can('manage'))
                ->url(fn () => ContractResource::getUrl('create', ['customer' => $this->getOwnerRecord()->id]))])
            ->recordActions([Action::make('open')->label('Open')->icon('heroicon-o-arrow-right')->url(fn (Contract $record) => ContractResource::getUrl('edit', ['record' => $record]))]);
    }
}
