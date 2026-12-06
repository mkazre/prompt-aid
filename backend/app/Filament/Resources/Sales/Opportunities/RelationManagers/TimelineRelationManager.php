<?php

namespace App\Filament\Resources\Sales\Opportunities\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Support\CrmUi;
use App\Models\Crm\Activity;
use App\Services\Crm\ActivityService;
use App\Services\Sales\Sales;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

/** Calls, meetings, notes and system events on the deal. */
class TimelineRelationManager extends RelationManager
{
    protected static string $relationship = 'activities';

    protected static ?string $title = 'Timeline';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('occurred_at', 'desc')->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('occurred_at')->label('When')->dateTime('j M Y H:i')->sortable(),
                TextColumn::make('kind')->label('Type')->badge()->formatStateUsing(fn ($state) => Activity::KINDS[$state] ?? $state)
                    ->color(fn ($state) => $state === 'system' ? 'gray' : 'info')->icon(fn ($state) => Activity::ICONS[$state] ?? null),
                TextColumn::make('summary')->wrap()->weight(fn (Activity $r) => $r->kind === 'system' ? null : 'bold')
                    ->description(fn (Activity $r) => trim(($r->outcome ? (Activity::OUTCOMES[$r->outcome] ?? '').'. ' : '').($r->body ?? '')) ?: null),
                TextColumn::make('user.name')->label('By')->placeholder('System'),
            ])
            ->filters([SelectFilter::make('kind')->label('Type')->options(Activity::KINDS)])
            ->headerActions([
                Action::make('log')->label('Log activity')->icon('heroicon-o-chat-bubble-left-ellipsis')->modalWidth('2xl')
                    ->visible(fn () => Sales::mayEdit($this->getOwnerRecord()))
                    ->schema(CrmUi::activityForm())
                    ->action(fn (array $data) => Acc::orHalt(fn () => app(ActivityService::class)->record('opportunity', $this->getOwnerRecord()->id, $data, Auth::user()), 'Activity saved')),
            ])
            ->recordActions([
                Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->visible(fn (Activity $record) => $record->kind !== 'system' && ($record->user_id === Auth::id() || Sales::can('setup')))
                    ->action(fn (Activity $record) => $record->delete()),
            ]);
    }
}
