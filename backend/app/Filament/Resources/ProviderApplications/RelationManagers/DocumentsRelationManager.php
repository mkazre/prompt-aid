<?php

namespace App\Filament\Resources\ProviderApplications\RelationManagers;

use App\Filament\Resources\ProviderApplications\ProviderApplicationResource;
use App\Services\Crm\ProviderGate;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;

/**
 * Documents arrive via the public "For Providers" upload; during stage 1 (intake) an officer can also add ones the
 * provider handed over in person or by email.
 */
class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Submitted documents';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('original_name')
            ->columns([
                TextColumn::make('label'),
                TextColumn::make('original_name')->label('File'),
                TextColumn::make('expires_at')->label('Expires')->badge()
                    ->formatStateUsing(fn ($state, $record) => \App\Services\Commerce\DocumentExpiryService::label($record->expires_at))
                    ->color(fn ($record) => \App\Services\Commerce\DocumentExpiryService::badgeColor($record->expires_at))
                    ->placeholder('No expiry')
                    ->sortable(),
                TextColumn::make('created_at')->dateTime()->label('Uploaded'),
            ])
            ->headerActions([
                Action::make('addDocument')
                    ->label('Add document')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->visible(fn () => ProviderGate::ready() && ProviderApplicationResource::canChangeDetails() && ProviderGate::stage($this->getOwnerRecord()) === 'intake')
                    ->schema([
                        TextInput::make('label')->label('What is it?')->required()->maxLength(120)->placeholder('e.g. HPCSA certificate, indemnity cover'),
                        FileUpload::make('path')->label('File')->required()->disk('public')->directory('provider-applications')->storeFileNamesIn('original_name')
                            ->maxSize(10240)->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp']),
                        DatePicker::make('expires_at')->label('Expiry date (if any)'),
                    ])
                    ->action(function (array $data) {
                        $this->getOwnerRecord()->documents()->create(['label' => $data['label'], 'path' => $data['path'],
                            'original_name' => mb_substr((string) ($data['original_name'] ?? basename($data['path'])), 0, 190), 'expires_at' => $data['expires_at'] ?? null]);
                        Notification::make()->title('Document added')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('download')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn ($record) => Storage::disk('public')->url($record->path))
                    ->openUrlInNewTab(),
                Action::make('setExpiry')
                    ->label('Set expiry')
                    ->icon('heroicon-o-calendar')
                    ->color('gray')
                    ->fillForm(fn ($record) => ['expires_at' => $record->expires_at?->toDateString()])
                    ->schema([
                        \Filament\Forms\Components\DatePicker::make('expires_at')->label('Expiry date')
                            ->helperText('Reminders go out 30, 7 and 0 days before. Leave empty if the document does not expire.'),
                    ])
                    ->action(fn ($record, array $data) => $record->update(['expires_at' => $data['expires_at'] ?: null])),
            ]);
    }
}
