<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\SupportTickets\SupportTicketResource;
use App\Models\SupportTicket;
use App\Services\Crm\PortalService;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Support tickets opened from the customer's business portal. */
class SupportTicketsRelationManager extends RelationManager
{
    protected static string $relationship = 'supportTickets';

    protected static ?string $title = 'Support';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return PortalService::ready() && SupportTicketResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['user', 'assignee']))->defaultSort('last_reply_at', 'desc')
            ->description('Tickets opened in the business portal. Reply from Support → Tickets.')
            ->columns([
                TextColumn::make('reference')->weight('bold')->description(fn (SupportTicket $r) => $r->subject)->wrap(),
                TextColumn::make('user.name')->label('From'),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => SupportTicket::STAFF_STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['open' => 'danger', 'awaiting_reply' => 'warning', 'resolved' => 'success'][$state] ?? 'gray'),
                TextColumn::make('assignee.name')->label('Assigned')->placeholder('—'),
                TextColumn::make('last_reply_at')->label('Last reply')->since(),
            ])
            ->recordActions([Action::make('open')->label('Open')->icon('heroicon-o-arrow-right')
                ->url(fn (SupportTicket $record) => SupportTicketResource::getUrl('edit', ['record' => $record]))]);
    }
}
