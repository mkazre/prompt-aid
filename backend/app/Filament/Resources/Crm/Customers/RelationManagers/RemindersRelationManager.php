<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Support\CrmUi;
use App\Models\Crm\Reminder;
use App\Services\Crm\ActivityService;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class RemindersRelationManager extends RelationManager
{
    protected static string $relationship = 'reminders';

    protected static ?string $title = 'Reminders';

    public function table(Table $table): Table
    {
        return $table->defaultSort('remind_at')->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('remind_at')->label('When')->dateTime('D j M Y H:i')->color(fn (Reminder $r) => ! $r->done_at && $r->remind_at->isPast() ? 'danger' : null),
                TextColumn::make('note')->wrap()->weight('bold'),
                TextColumn::make('user.name')->label('For'),
                TextColumn::make('done_at')->label('Done')->since()->placeholder('Open'),
            ])
            ->filters([TernaryFilter::make('open')->label('Open only')->default(true)->queries(true: fn ($q) => $q->whereNull('done_at'), false: fn ($q) => $q->whereNotNull('done_at'), blank: fn ($q) => $q)])
            ->headerActions([CrmUi::reminderAction(fn () => ['customer', $this->getOwnerRecord()->id])])
            ->recordActions([Action::make('done')->label(fn (Reminder $record) => $record->done_at ? 'Not done' : 'Done')->icon('heroicon-o-check')
                ->action(fn (Reminder $record) => app(ActivityService::class)->done($record, Auth::user()))]);
    }
}
