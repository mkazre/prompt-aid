<?php

namespace App\Filament\Resources\Sales\Opportunities\RelationManagers;

use App\Filament\Resources\Sales\Approvals\ApprovalResource;
use App\Models\Sales\Approval;
use App\Services\Crm\Crm;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Discount approval requests on this deal. */
class ApprovalsRelationManager extends RelationManager
{
    protected static string $relationship = 'approvals';

    protected static ?string $title = 'Discount approvals';

    public function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->modifyQueryUsing(fn ($query) => $query->with(['requester', 'decider']))
            ->emptyStateHeading('No approvals asked for')
            ->columns([
                TextColumn::make('created_at')->label('Asked')->dateTime('j M Y H:i'),
                TextColumn::make('requester.name')->label('By'),
                TextColumn::make('discount')->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 2), '0'), '.').'%')->alignEnd()
                    ->description(fn (Approval $r) => Crm::money($r->amount)),
                TextColumn::make('reason')->wrap(),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Approval::STATUSES[$state] ?? $state)->color(fn ($state) => ApprovalResource::COLORS[$state] ?? 'gray')
                    ->description(fn (Approval $r) => $r->status === 'pending' ? (Approval::LEVELS[$r->level] ?? null) : (trim(($r->decider?->name ?? '').($r->decision_note ? ': '.$r->decision_note : '')) ?: null)),
            ]);
    }
}
