<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Crm\Projects\ProjectResource;
use App\Models\Crm\Project;
use App\Models\Crm\TimeEntry;
use App\Services\Crm\Crm;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'projects';

    protected static ?string $title = 'Projects';

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done')])
            ->withSum(['timeEntries as minutes' => fn ($q) => $q->whereNull('started_at')], 'minutes'))->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->weight('bold')->description(fn (Project $r) => $r->number),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Project::STATUSES[$state] ?? $state)->color(fn ($state) => Project::COLORS[$state] ?? 'gray'),
                TextColumn::make('progress')->state(fn (Project $r) => $r->tasks_count ? (int) round($r->done_count / $r->tasks_count * 100).'%' : '—'),
                TextColumn::make('minutes')->label('Time')->formatStateUsing(fn ($state) => TimeEntry::format((int) $state))->placeholder('0:00'),
                TextColumn::make('due_date')->label('Deadline')->date('j M Y')->placeholder('—'),
            ])
            ->headerActions([Action::make('new')->label('New project')->icon('heroicon-o-plus')->visible(fn () => Crm::can('manage'))
                ->url(fn () => ProjectResource::getUrl('create', ['customer' => $this->getOwnerRecord()->id]))])
            ->recordActions([Action::make('open')->label('Open')->icon('heroicon-o-arrow-right')->url(fn (Project $record) => ProjectResource::getUrl('edit', ['record' => $record]))]);
    }
}
