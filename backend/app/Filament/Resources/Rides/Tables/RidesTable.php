<?php

namespace App\Filament\Resources\Rides\Tables;

use App\Models\DriverProfile;
use App\Models\Ride;
use App\Services\Rides\RideDispatchService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class RidesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('ride_ref')->searchable()->weight('bold'),
                TextColumn::make('patient.user.name')->label('Patient')->searchable(),
                TextColumn::make('driver.user.name')->label('Driver')->searchable()->placeholder('Unassigned'),
                TextColumn::make('pickup_address')->limit(30),
                TextColumn::make('dropoff_address')->limit(30),
                TextColumn::make('distance_km')->numeric()->suffix(' km')->sortable(),
                TextColumn::make('fare_final')->money('ZAR')->sortable()->placeholder('—'),
                TextColumn::make('status')
                    ->badge()
                    // Expired = closed by the system (no driver in time / stale), shown distinctly from a person's cancel.
                    ->formatStateUsing(fn (string $state, Ride $record): string => $record->isExpired() ? 'expired' : (! $record->isTerminal() && $record->isStale() ? $state.' (stale)' : $state))
                    ->color(fn (string $state): string => match ($state) {
                        'completed' => 'success',
                        'requested', 'accepted', 'driver_enroute', 'arrived', 'in_progress' => 'warning',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('requested_at')->dateTime()->sortable(),
                TextColumn::make('scheduled_for')->dateTime()->sortable()->placeholder('—')->toggleable(),
                // Patient's rating of the trip: stars + compliment / issue chips.
                TextColumn::make('patient_rating_summary')->label('Patient rating')
                    ->state(fn (Ride $record): ?string => $record->review
                        ? str_repeat('★', (int) $record->review->rating).((array) $record->review->tags ? ' · '.implode(', ', (array) $record->review->tags) : '')
                        : null)
                    ->wrap()->placeholder('—')->toggleable(),
                TextColumn::make('is_return')->badge()->label('Type')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Return leg' : 'Outbound')
                    ->color(fn (bool $state): string => $state ? 'info' : 'gray')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('lifecycle')->label('Active / History')
                    ->options(['active' => 'Active (live now)', 'history' => 'History (closed)', 'expired' => 'Expired (closed by system)'])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'active' => $query->whereNotIn('status', Ride::TERMINAL),
                        'history' => $query->whereIn('status', Ride::TERMINAL),
                        'expired' => $query->where('status', Ride::STATUS_CANCELLED)->where('cancelled_by', Ride::CANCELLED_BY_SYSTEM),
                        default => $query,
                    }),
                SelectFilter::make('status')->options([
                    'requested' => 'Requested', 'accepted' => 'Accepted', 'driver_enroute' => 'Driver En Route',
                    'arrived' => 'Arrived', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
                ]),
            ])
            ->recordActions([
                // Manual fallback for unassigned rides regardless of which
                // auto-assign/self-assign queue mode is active for that ride's
                // context — a super_admin can always step in and pick a driver.
                Action::make('assignDriver')
                    ->label('Assign driver')
                    ->icon('heroicon-o-user-plus')
                    ->visible(fn (Ride $record): bool => $record->driver_profile_id === null && $record->status === Ride::STATUS_REQUESTED)
                    ->schema([
                        Select::make('driver_profile_id')
                            ->label('Driver')
                            ->options(fn (Ride $record): array => DriverProfile::query()
                                ->where('availability', DriverProfile::AVAILABLE)
                                ->where('status', 'active')
                                ->whereIn('vehicle_type', RideDispatchService::compatibleVehicleTypes((string) $record->vehicle_type))
                                ->with('user')
                                ->get()
                                ->mapWithKeys(fn (DriverProfile $driver): array => [$driver->id => "{$driver->user->name} ({$driver->vehicle_type})"])
                                ->all())
                            ->required()
                            ->searchable(),
                    ])
                    ->action(function (array $data, Ride $record, RideDispatchService $dispatch): void {
                        $driver = DriverProfile::query()->findOrFail($data['driver_profile_id']);
                        try {
                            $dispatch->reassignByAdmin($record, $driver);
                            Notification::make()->title('Driver assigned')->success()->send();
                        } catch (\App\Services\Rides\RideActionException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('view')
                    ->label('View')
                    ->icon('heroicon-o-eye')
                    ->url(fn (Ride $record): string => \App\Filament\Resources\Rides\RideResource::getUrl('view', ['record' => $record])),
                EditAction::make(),
            ])
            // Streamed CSV download (no queue): current filters/search/sort, or the ticked rows.
            ->headerActions([
                \App\Support\CsvExport::headerAction('rides'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    \App\Support\CsvExport::bulkAction('rides'),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
