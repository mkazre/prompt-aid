<?php

namespace App\Filament\Resources\Crm\Projects\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Crm\Milestone;
use App\Services\Crm\Crm;
use App\Services\Crm\ProjectService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class MilestonesRelationManager extends RelationManager
{
    protected static string $relationship = 'milestones';

    protected static ?string $title = 'Milestones';

    public function isReadOnly(): bool
    {
        return false;
    }

    private function schema(): array
    {
        $fixed = $this->getOwnerRecord()->billing_type === 'fixed';

        return [Grid::make(3)->schema([
            TextInput::make('name')->required()->maxLength(255)->columnSpan($fixed ? 1 : 2),
            DatePicker::make('due_date')->label('Due')->native(false),
            TextInput::make('amount')->label('Amount to bill (excl. VAT)')->numeric()->prefix('R')->minValue(0)->visible($fixed),
        ])];
    }

    public function table(Table $table): Table
    {
        $p = $this->getOwnerRecord();
        $svc = fn () => app(ProjectService::class);

        return $table->reorderable('sort', fn () => Crm::can('manage'))->defaultSort('sort')
            ->modifyQueryUsing(fn ($query) => $query->with('invoice')->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done')]))
            ->columns([
                TextColumn::make('name')->weight('bold')->description(fn (Milestone $r) => $r->tasks_count ? $r->done_count.' / '.$r->tasks_count.' tasks done' : null),
                TextColumn::make('due_date')->label('Due')->date('j M Y')->placeholder('—')->color(fn (Milestone $r) => ! $r->completed_at && $r->due_date?->lt(now()->startOfDay()) ? 'danger' : null),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => $state ? Crm::money($state) : '')->alignEnd()->visible($p->billing_type === 'fixed'),
                TextColumn::make('completed_at')->label('Reached')->date('j M Y')->placeholder('Not yet'),
                TextColumn::make('invoice.number')->label('Invoice')->placeholder(fn (Milestone $r) => $r->invoice_id ? 'Draft' : '—')->visible($p->billing_type === 'fixed'),
            ])
            ->headerActions([
                Action::make('newMilestone')->label('New milestone')->icon('heroicon-o-flag')->visible(fn () => Crm::can('manage'))->modalWidth('2xl')
                    ->schema($this->schema())->action(fn (array $data) => Acc::orHalt(fn () => $svc()->saveMilestone($p, null, $data), 'Milestone added')),
            ])
            ->recordActions([
                Action::make('reached')->label(fn (Milestone $record) => $record->completed_at ? 'Not reached' : 'Reached')->icon('heroicon-o-check')
                    ->visible(fn () => Crm::can('manage'))->action(fn (Milestone $record) => Acc::orHalt(fn () => $svc()->completeMilestone($record, Auth::user()))),
                Action::make('invoice')->label('Invoice')->icon('heroicon-o-banknotes')
                    ->visible(fn (Milestone $record) => Crm::can('manage') && Acc::can('post') && $p->billing_type === 'fixed' && ! $record->invoice_id && $record->amount)
                    ->requiresConfirmation()->modalDescription(fn (Milestone $record) => 'Creates a DRAFT invoice for '.Crm::money($record->amount).' (excl. VAT). Approve it in Accounting.')
                    ->action(function (Milestone $record) use ($svc) {
                        if (Acc::orHalt(fn () => $svc()->invoiceMilestone($record, Auth::user()))) {
                            Notification::make()->success()->title('Draft invoice created')->send();
                        }
                    }),
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->visible(fn () => Crm::can('manage'))->modalWidth('2xl')
                    ->fillForm(fn (Milestone $record) => $record->only(['name', 'due_date', 'amount']))->schema($this->schema())
                    ->action(fn (Milestone $record, array $data) => Acc::orHalt(fn () => $svc()->saveMilestone($p, $record, $data), 'Saved')),
                DeleteAction::make()->visible(fn (Milestone $record) => Crm::can('manage') && ! $record->invoice_id),
            ]);
    }
}
