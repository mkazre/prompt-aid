<?php

namespace App\Filament\Resources\Marketing\Suppressions;

use App\Filament\Resources\Marketing\Suppressions\Pages\ManageSuppressions;
use App\Models\Marketing\Suppression;
use App\Services\Marketing\Marketing;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → Marketing → Do-not-email list. Unsubscribes can't be removed by staff (only the person can sign up again). */
class SuppressionResource extends Resource
{
    protected static ?string $model = Suppression::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-no-symbol';

    protected static string|UnitEnum|null $navigationGroup = Marketing::GROUP;

    protected static ?string $navigationLabel = 'Do-not-email list';

    protected static ?string $modelLabel = 'address';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'marketing/do-not-email';

    public static function canViewAny(): bool
    {
        return Marketing::can('view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return Marketing::can('manage') && in_array($record->reason, ['manual', 'bounced'], true);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('email')->searchable()->weight('bold'),
                TextColumn::make('reason')->badge()->formatStateUsing(fn ($state) => Suppression::REASONS[$state] ?? $state)
                    ->color(fn ($state) => $state === 'unsubscribed' ? 'gray' : 'warning'),
                TextColumn::make('source')->placeholder('—')->wrap(),
                TextColumn::make('created_at')->label('Added')->dateTime('j M Y, H:i')->sortable(),
            ])
            ->filters([SelectFilter::make('reason')->options(Suppression::REASONS)])
            ->recordActions([
                DeleteAction::make()->label('Remove')->visible(fn (Suppression $record) => self::canDelete($record)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuppressions::route('/')];
    }
}
