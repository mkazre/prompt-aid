<?php

namespace App\Filament\Resources\Accounting\CostCentres;

use App\Filament\Resources\Accounting\CostCentres\Pages\ManageCostCentres;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\CostCentre;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/** Departments / projects / service lines for P&L by cost centre (e.g. Shuttle, Pharmacy, Marketing, Head office). */
class CostCentreResource extends Resource
{
    protected static ?string $model = CostCentre::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|UnitEnum|null $navigationGroup = Acc::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Cost centres';

    protected static ?string $modelLabel = 'cost centre';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'accounting/cost-centres';

    public static function canViewAny(): bool
    {
        return Acc::can('view');
    }

    public static function canCreate(): bool
    {
        return Acc::can('manage');
    }

    public static function canEdit($record): bool
    {
        return Acc::can('manage');
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->required()->maxLength(20)->unique(ignoreRecord: true)->placeholder('e.g. SHUTTLE'),
            TextInput::make('name')->required()->maxLength(255)->placeholder('e.g. Patient transport'),
            TextInput::make('description')->maxLength(255)->columnSpanFull(),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('code')
            ->columns([
                TextColumn::make('code')->searchable()->sortable()->weight('bold'),
                TextColumn::make('name')->searchable(),
                TextColumn::make('description')->limit(50)->toggleable(),
                TextColumn::make('used')->label('Lines posted')->state(fn (CostCentre $r) => DB::table('acc_journal_lines')->where('cost_centre_id', $r->id)->count())->alignEnd(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')
                    ->visible(fn (CostCentre $r) => Acc::can('manage') && ! DB::table('acc_journal_lines')->where('cost_centre_id', $r->id)->exists())
                    ->requiresConfirmation()->action(fn (CostCentre $record) => $record->delete()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCostCentres::route('/')];
    }
}
