<?php

namespace App\Filament\Resources\ProviderApplications\Tables;

use App\Models\ProviderApplication;
use App\Services\Crm\ProviderGate;
use Illuminate\Database\Eloquent\Builder;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ProviderApplicationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('business_name')->searchable()->weight('bold'),
                TextColumn::make('type')->badge()->formatStateUsing(fn (string $state): string => ucfirst(str_replace('_', ' ', $state))),
                TextColumn::make('notes')->label('Kind')->limit(40)->placeholder('—')->toggleable(),
                TextColumn::make('source')->label('From')->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === 'app' ? 'App sign-up (own login)' : 'Website form')
                    ->color(fn (?string $state): string => $state === 'app' ? 'info' : 'gray'),
                TextColumn::make('contact_name')->label('Contact'),
                TextColumn::make('email')->searchable()->copyable(),
                TextColumn::make('phone'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst(str_replace('_', ' ', $state)))
                    ->color(fn (string $state): string => match ($state) {
                        ProviderApplication::STATUS_APPROVED => 'success',
                        ProviderApplication::STATUS_SUBMITTED, ProviderApplication::STATUS_UNDER_REVIEW => 'warning',
                        ProviderApplication::STATUS_REJECTED => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('gate')->label('Gate')->badge()->visible(fn () => ProviderGate::ready())
                    ->state(fn (ProviderApplication $r) => ProviderGate::STAGES[ProviderGate::stage($r)])
                    ->color(fn (ProviderApplication $r) => ['intake' => 'warning', 'verification' => 'info', 'approved' => 'success', 'rejected' => 'gray'][ProviderGate::stage($r)])
                    ->description(fn (ProviderApplication $r) => ProviderGate::stage($r) === 'intake' && $r->sent_back_reason ? 'Sent back' : null),
                TextColumn::make('created_at')->label('Submitted')->dateTime()->sortable(),
                TextColumn::make('reviewer.name')->label('Reviewed by')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('gate')->label('Gate stage')->visible(fn () => ProviderGate::ready())
                    ->options(['intake' => 'Stage 1 · Intake', 'verification' => 'Stage 2 · Verification'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'intake' => $query->whereIn('status', [ProviderApplication::STATUS_SUBMITTED, ProviderApplication::STATUS_UNDER_REVIEW])->whereNull('intake_at'),
                        'verification' => $query->whereIn('status', [ProviderApplication::STATUS_SUBMITTED, ProviderApplication::STATUS_UNDER_REVIEW])->whereNotNull('intake_at'),
                        default => $query,
                    }),
                SelectFilter::make('status')->options([
                    ProviderApplication::STATUS_SUBMITTED => 'Submitted',
                    ProviderApplication::STATUS_UNDER_REVIEW => 'Under review',
                    ProviderApplication::STATUS_APPROVED => 'Approved',
                    ProviderApplication::STATUS_REJECTED => 'Rejected',
                ]),
                SelectFilter::make('type')->options([
                    ProviderApplication::TYPE_CLINIC => 'Clinic',
                    ProviderApplication::TYPE_DOCTOR => 'Doctor',
                    ProviderApplication::TYPE_PHARMACY => 'Pharmacy',
                    ProviderApplication::TYPE_THIRD_PARTY => 'Lab / specialist / other',
                ]),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
