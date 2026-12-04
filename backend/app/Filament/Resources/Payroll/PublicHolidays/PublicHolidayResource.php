<?php

namespace App\Filament\Resources\Payroll\PublicHolidays;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\PublicHolidays\Pages\ManagePublicHolidays;
use App\Models\Hr\PublicHoliday;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use UnitEnum;

/** Staff → Payroll setup → Public holidays: extra days declared for a year (the statutory ones are built in). */
class PublicHolidayResource extends Resource
{
    protected static ?string $model = PublicHoliday::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_SETUP_GROUP;

    protected static ?string $navigationLabel = 'Public holidays';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'payroll/public-holidays';

    public static function canViewAny(): bool
    {
        return Acc::can('hr');
    }

    public static function canCreate(): bool
    {
        return Acc::can('hr');
    }

    public static function canEdit(Model $record): bool
    {
        return Acc::can('hr');
    }

    public static function canDelete(Model $record): bool
    {
        return Acc::can('hr');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            DatePicker::make('date')->required()->native(false)->rule(fn (?PublicHoliday $record) => Rule::unique('hr_public_holidays', 'date')->ignore($record?->id)),
            TextInput::make('name')->required()->maxLength(255)->placeholder('e.g. Local government elections'),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('date', 'desc')
            ->columns([TextColumn::make('date')->date('D j M Y')->sortable(), TextColumn::make('name')->weight('bold')])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No extra days declared')->emptyStateDescription('The 12 statutory public holidays (and Sunday → Monday) are already built in — see the list above.');
    }

    public static function getPages(): array
    {
        return ['index' => ManagePublicHolidays::route('/')];
    }
}
