<?php

namespace App\Filament\Resources\Sales\Setup\Stages;

use App\Filament\Resources\Sales\Setup\Stages\Pages\ManageStages;
use App\Models\Sales\Stage;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → Sales setup → Stages: the steps of the pipeline, each with a win probability and forecast category. */
class StageResource extends Resource
{
    protected static ?string $model = Stage::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static string|UnitEnum|null $navigationGroup = Sales::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Stages';

    protected static ?string $modelLabel = 'stage';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'sales/setup/stages';

    public static function canViewAny(): bool
    {
        return Sales::can('setup');
    }

    public static function canCreate(): bool
    {
        return Sales::can('setup');
    }

    public static function canEdit(Model $record): bool
    {
        return Sales::can('setup');
    }

    public static function canDelete(Model $record): bool
    {
        return Sales::can('setup') && ! $record->isClosed() && ! $record->opportunities()->exists()
            && \App\Models\Sales\StageHistory::query()->where(fn ($q) => $q->where('from_stage_id', $record->id)->orWhere('to_stage_id', $record->id))->doesntExist();
    }

    public static function form(Schema $schema): Schema
    {
        $closed = fn (?Stage $record) => (bool) $record?->isClosed();

        return $schema->components([Grid::make(2)->schema([
            TextInput::make('name')->required()->maxLength(60)->unique(ignoreRecord: true),
            ColorPicker::make('color')->required()->default('#60a5fa'),
            TextInput::make('probability')->label('Chance of winning')->numeric()->minValue(0)->maxValue(99)->suffix('%')->required()->default(20)
                ->disabled($closed)->helperText(fn (?Stage $record) => $record?->isClosed() ? 'Fixed: won is 100%, lost is 0%.' : 'Deals moved here take this probability.'),
            Select::make('forecast_category')->label('Forecast category')->required()->default('pipeline')->disabled($closed)
                ->options(fn (?Stage $record) => $record?->isClosed() ? Stage::CATEGORIES : collect(Stage::CATEGORIES)->only(['pipeline', 'best_case', 'commit'])->all())
                ->helperText('Pipeline = early; Best case = could close; Commit = we expect to close it.'),
            TextInput::make('sort')->label('Order')->numeric()->minValue(0)->maxValue(999)->required()->default(fn () => (int) Stage::query()->where('is_won', false)->where('is_lost', false)->max('sort') + 5),
            Toggle::make('is_active')->label('Active')->default(true)->inline(false)->disabled($closed),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->reorderable('sort')
            ->columns([
                ColorColumn::make('color')->label(''),
                TextColumn::make('name')->weight('bold')->description(fn (Stage $r) => $r->is_won ? 'Closing stage: won' : ($r->is_lost ? 'Closing stage: lost' : null)),
                TextColumn::make('probability')->suffix('%')->alignEnd(),
                TextColumn::make('forecast_category')->label('Forecast')->formatStateUsing(fn ($state) => Stage::CATEGORIES[$state] ?? $state)->badge()->color('gray'),
                TextColumn::make('opportunities_count')->counts(['opportunities' => fn ($query) => $query->where('status', 'open')])->label('Open deals')->alignEnd(),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->recordActions([EditAction::make()->modalWidth('3xl')->after(fn () => ManageStages::keepClosedLast()), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageStages::route('/')];
    }
}
