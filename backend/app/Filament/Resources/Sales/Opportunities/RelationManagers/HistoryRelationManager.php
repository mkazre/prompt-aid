<?php

namespace App\Filament\Resources\Sales\Opportunities\RelationManagers;

use App\Models\Sales\StageHistory;
use App\Services\Crm\Crm;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Every stage move, with the value and close date at the time. */
class HistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'history';

    protected static ?string $title = 'Stage history';

    public function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with(['fromStage', 'toStage', 'user']))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y H:i'),
                TextColumn::make('toStage.name')->label('Moved to')->weight('bold')->description(fn (StageHistory $r) => $r->fromStage ? 'from '.$r->fromStage->name : 'created'),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => Crm::money($state))->alignEnd(),
                TextColumn::make('probability')->suffix('%')->alignEnd(),
                TextColumn::make('close_date')->label('Close')->date('j M Y'),
                TextColumn::make('user.name')->label('By')->placeholder('System'),
            ]);
    }
}
