<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Support\CrmUi;
use App\Models\Crm\Activity;
use App\Services\Crm\Crm;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Calls, meetings, notes and system events for the customer. */
class TimelineRelationManager extends RelationManager
{
    protected static string $relationship = 'activities';

    protected static ?string $title = 'Timeline';

    public function table(Table $table): Table
    {
        return $table->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')->label('When')->dateTime('j M Y H:i')->sortable(),
                TextColumn::make('kind')->label('Type')->badge()->formatStateUsing(fn ($state) => Activity::KINDS[$state] ?? $state)
                    ->color(fn ($state) => $state === 'system' ? 'gray' : 'info')->icon(fn ($state) => Activity::ICONS[$state] ?? null),
                TextColumn::make('summary')->wrap()->weight(fn (Activity $r) => $r->kind === 'system' ? null : 'bold')
                    ->description(fn (Activity $r) => trim(($r->outcome ? (Activity::OUTCOMES[$r->outcome] ?? '').'. ' : '').($r->body ?? '')) ?: null),
                TextColumn::make('user.name')->label('By')->placeholder('System'),
            ])
            ->filters([SelectFilter::make('kind')->label('Type')->options(Activity::KINDS)])
            ->headerActions([CrmUi::activityAction(fn () => ['customer', $this->getOwnerRecord()->id])])
            ->recordActions([
                Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->visible(fn (Activity $record) => $record->kind !== 'system' && ($record->user_id === Auth::id() || Crm::can('setup')))
                    ->action(fn (Activity $record) => $record->delete()),
            ]);
    }
}
