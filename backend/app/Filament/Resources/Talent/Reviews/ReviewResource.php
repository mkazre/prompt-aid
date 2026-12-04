<?php

namespace App\Filament\Resources\Talent\Reviews;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Reviews\Pages\ManageReviews;
use App\Filament\Support\TalentActions;
use App\Models\Hr\Review;
use App\Models\Hr\ReviewCycle;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → People & talent → Performance reviews: everyone's reviews; HR finalises (calibration). */
class ReviewResource extends Resource
{
    protected static ?string $model = Review::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static string|UnitEnum|null $navigationGroup = Acc::TALENT_GROUP;

    protected static ?string $navigationLabel = 'Performance reviews';

    protected static ?string $modelLabel = 'review';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'people/reviews';

    public static function canViewAny(): bool
    {
        return Acc::can('hr');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }
        $n = Review::query()->where('status', 'calibration')->count();

        return $n ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'reviewer', 'cycle']))
            ->defaultSort('updated_at', 'desc')
            ->columns(TalentActions::reviewColumns())
            ->filters([
                SelectFilter::make('cycle_id')->label('Cycle')->options(fn () => ReviewCycle::query()->orderByDesc('period_end')->pluck('name', 'id')),
                SelectFilter::make('status')->options(Review::STATUSES),
            ])
            ->recordActions(TalentActions::reviewActions('hr'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageReviews::route('/')];
    }
}
