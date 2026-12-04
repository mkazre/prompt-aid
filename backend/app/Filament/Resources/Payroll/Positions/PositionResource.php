<?php

namespace App\Filament\Resources\Payroll\Positions;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Positions\Pages\ManagePositions;
use App\Models\Hr\Department;
use App\Models\Hr\Position;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class PositionResource extends Resource
{
    protected static ?string $model = Position::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_GROUP;

    protected static ?string $navigationLabel = 'Positions';

    protected static ?int $navigationSort = 9;

    protected static ?string $slug = 'payroll/positions';

    public static function canViewAny(): bool
    {
        return Acc::can('payroll');
    }

    public static function canCreate(): bool
    {
        return Acc::can('payroll');
    }

    public static function canEdit(Model $record): bool
    {
        return Acc::can('payroll');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            TextInput::make('title')->required()->maxLength(255),
            Select::make('department_id')->label('Department')->options(fn () => Department::options())->searchable(),
            Select::make('occupational_level')->label('Occupational level (Employment Equity)')->options(Position::LEVELS)->required(),
            Select::make('reports_to_id')->label('Reports to')->options(fn (?Position $record) => Position::query()->when($record, fn ($query) => $query->whereKeyNot($record->id))->orderBy('title')->pluck('title', 'id'))->searchable(),
            TextInput::make('ofo_code')->label('OFO code (Skills Plan)')->maxLength(20),
            TextInput::make('grade')->label('Grade / band')->maxLength(20),
            TextInput::make('salary_min')->label('Salary band from (monthly)')->numeric()->prefix('R'),
            TextInput::make('salary_max')->label('Salary band to (monthly)')->numeric()->prefix('R'),
            TextInput::make('headcount')->label('Approved headcount')->numeric()->default(1)->minValue(0),
            Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            Textarea::make('description')->label('Job description / key outputs')->rows(4)->columnSpanFull(),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('title')
            ->columns([
                TextColumn::make('title')->searchable()->weight('bold')->description(fn (Position $r) => $r->reportsTo ? 'Reports to '.$r->reportsTo->title : null),
                TextColumn::make('department.name')->placeholder('—'),
                TextColumn::make('occupational_level')->label('Level')->formatStateUsing(fn ($state) => Position::LEVELS[$state] ?? '—')->wrap()->toggleable(),
                TextColumn::make('employees_count')->counts(['employees' => fn ($query) => $query->where('is_active', true)])->label('Filled')
                    ->formatStateUsing(fn ($state, Position $r) => $state.' / '.$r->headcount),
                TextColumn::make('grade')->toggleable(),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->filters([SelectFilter::make('department_id')->label('Department')->options(fn () => Department::options())])
            ->recordActions([EditAction::make()->modalWidth('4xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePositions::route('/')];
    }
}
