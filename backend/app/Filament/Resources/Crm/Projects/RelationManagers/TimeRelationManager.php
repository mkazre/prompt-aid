<?php

namespace App\Filament\Resources\Crm\Projects\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Support\CrmWorkUi;
use App\Models\Crm\TimeEntry;
use App\Services\Crm\Crm;
use App\Services\Crm\TimeService;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class TimeRelationManager extends RelationManager
{
    protected static string $relationship = 'timeEntries';

    protected static ?string $title = 'Time';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        $p = $this->getOwnerRecord();
        $mine = fn (TimeEntry $r) => ! $r->invoice_id && ($r->user_id === Auth::id() || Crm::can('manage'));

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'task', 'invoice']))->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')->date('D j M Y')->sortable(),
                TextColumn::make('user.name')->label('Who'),
                TextColumn::make('task.title')->label('Task')->placeholder('General')->wrap()->description(fn (TimeEntry $r) => $r->note),
                TextColumn::make('minutes')->label('Time')->formatStateUsing(fn ($state, TimeEntry $r) => $r->isRunning() ? 'running…' : TimeEntry::format((int) $state))->alignEnd()
                    ->color(fn (TimeEntry $r) => $r->isRunning() ? 'danger' : null),
                IconColumn::make('is_billable')->label('Billable')->boolean()->visible($p->billing_type === 'hourly'),
                TextColumn::make('amount')->label('Value')->state(fn (TimeEntry $r) => $r->amount())->formatStateUsing(fn ($state) => $state ? Crm::money($state) : '—')->alignEnd()->visible($p->billing_type === 'hourly'),
                TextColumn::make('invoice_id')->label('Invoiced')->formatStateUsing(fn ($state, TimeEntry $r) => $r->invoice?->number ?: 'Draft')->placeholder('Not yet')->visible($p->billing_type === 'hourly'),
            ])
            ->filters([
                SelectFilter::make('who')->label('Who')->options(fn () => Crm::teamOptions())->query(fn (Builder $query, array $data) => $data['value'] ? $query->where('user_id', $data['value']) : $query),
                SelectFilter::make('billed')->label('Invoiced')->options(['no' => 'Not yet', 'yes' => 'Invoiced'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) { 'no' => $query->whereNull('invoice_id'), 'yes' => $query->whereNotNull('invoice_id'), default => $query }),
            ])
            ->headerActions([
                Action::make('log')->label('Log time')->icon('heroicon-o-clock')->modalWidth('xl')
                    ->visible(fn () => $p->isOpen() && TimeService::canLog($p, null, Auth::user()))
                    ->schema(CrmWorkUi::timeSchema([$p->id, 0]))
                    ->action(fn (array $data) => Acc::orHalt(fn () => app(TimeService::class)->log($data + ['project_id' => $p->id], Auth::user()), 'Time logged')),
            ])
            ->recordActions([
                Action::make('stop')->label('Stop')->icon('heroicon-o-stop-circle')->color('danger')
                    ->visible(fn (TimeEntry $record) => $record->isRunning() && ($record->user_id === Auth::id() || Crm::can('manage')))
                    ->action(fn (TimeEntry $record) => Acc::orHalt(fn () => app(TimeService::class)->stop($record, Auth::user()), 'Timer stopped')),
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->modalWidth('xl')
                    ->visible(fn (TimeEntry $record) => ! $record->isRunning() && $mine($record))
                    ->fillForm(fn (TimeEntry $record) => ['task_id' => $record->task_id, 'date' => $record->date?->toDateString(), 'time' => TimeEntry::format($record->minutes), 'note' => $record->note, 'is_billable' => $record->is_billable])
                    ->schema(CrmWorkUi::timeSchema([$p->id, 0]))
                    ->action(fn (TimeEntry $record, array $data) => Acc::orHalt(fn () => app(TimeService::class)->log($data + ['project_id' => $p->id], Auth::user(), $record), 'Saved')),
                Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->visible(fn (TimeEntry $record) => $mine($record))
                    ->action(fn (TimeEntry $record) => Acc::orHalt(fn () => app(TimeService::class)->delete($record, Auth::user()), 'Deleted')),
            ]);
    }
}
