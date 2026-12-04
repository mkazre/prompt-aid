<?php

namespace App\Filament\Resources\Payroll\Departments;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Departments\Pages\ManageDepartments;
use App\Models\Accounting\CostCentre;
use App\Models\Accounting\Employee;
use App\Models\Hr\Department;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_GROUP;

    protected static ?string $navigationLabel = 'Departments';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'payroll/departments';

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
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('code')->maxLength(20),
            Select::make('parent_id')->label('Part of')->options(fn (?Department $record) => Department::query()->when($record, fn ($query) => $query->whereKeyNot($record->id))->orderBy('name')->pluck('name', 'id'))->searchable(),
            Select::make('manager_employee_id')->label('Head of department')->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))->searchable(),
            Select::make('cost_centre_id')->label('Cost centre (payroll journal)')->options(fn () => CostCentre::options()),
            Toggle::make('is_active')->label('Active')->default(true)->inline(false),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold')->description(fn (Department $r) => $r->parent?->name ? 'Part of '.$r->parent->name : null),
                TextColumn::make('code')->toggleable(),
                TextColumn::make('manager.name')->label('Head')->placeholder('—'),
                TextColumn::make('employees_count')->counts(['employees' => fn ($query) => $query->where('is_active', true)])->label('Staff'),
                TextColumn::make('costCentre.name')->label('Cost centre')->placeholder('—')->toggleable(),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->recordActions([EditAction::make()->modalWidth('4xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDepartments::route('/')];
    }
}
