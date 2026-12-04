<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\AccountingDocument;
use App\Models\Accounting\Invoice;
use App\Services\Crm\Crm;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Read-only: the customer's invoices from Accounting. */
class InvoicesRelationManager extends RelationManager
{
    protected static string $relationship = 'invoices';

    protected static ?string $title = 'Invoices';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Crm::can('view');
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('number')->label('No.')->weight('bold')->placeholder('Draft'),
                TextColumn::make('date')->date('j M Y'),
                TextColumn::make('due_date')->label('Due')->date('j M Y')->color(fn (Invoice $r) => $r->isOverdue() ? 'danger' : null),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Invoice::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['paid' => 'success', 'approved' => 'warning', 'partial' => 'warning', 'void' => 'gray', 'draft' => 'gray'][$state] ?? 'gray'),
                TextColumn::make('total')->formatStateUsing(fn ($state) => Crm::money($state))->alignEnd(),
                TextColumn::make('balance')->label('Owing')->state(fn (Invoice $r) => in_array($r->status, ['approved', 'partial'], true) ? $r->balanceDue() : 0)
                    ->formatStateUsing(fn ($state) => $state > 0 ? Crm::money($state) : '—')->alignEnd(),
            ])
            ->filters([SelectFilter::make('status')->options(Invoice::STATUSES)])
            ->recordActions([Action::make('print')->label('View')->icon('heroicon-o-printer')->visible(fn (Invoice $record) => Acc::can('view'))
                ->url(fn (Invoice $record) => route('accounting.print.document', ['kind' => 'invoice', 'id' => $record->id]), shouldOpenInNewTab: true)]);
    }
}
