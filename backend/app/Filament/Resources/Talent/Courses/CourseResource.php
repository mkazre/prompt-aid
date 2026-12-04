<?php

namespace App\Filament\Resources\Talent\Courses;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Courses\Pages\ManageCourses;
use App\Models\Hr\Course;
use App\Models\Hr\Department;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → Payroll setup → Training courses: the catalogue, validity of certificates, and what is mandatory. */
class CourseResource extends Resource
{
    protected static ?string $model = Course::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_SETUP_GROUP;

    protected static ?string $navigationLabel = 'Training courses';

    protected static ?string $modelLabel = 'course';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'people/courses';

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
        return Acc::can('hr') && ! $record->records()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(3)->schema([
            TextInput::make('name')->required()->maxLength(255)->columnSpan(2),
            Select::make('category')->options(Course::CATEGORIES)->required()->default('technical'),
            TextInput::make('provider')->label('Training provider')->maxLength(255),
            Select::make('delivery')->options(Course::DELIVERY)->required()->default('in_person'),
            TextInput::make('duration_hours')->label('Hours')->numeric()->minValue(0),
            TextInput::make('cost_per_person')->label('Cost per person')->numeric()->minValue(0)->prefix('R'),
            TextInput::make('validity_months')->label('Certificate valid for (months)')->numeric()->minValue(1)->maxValue(240)->helperText('Blank = does not expire'),
            Toggle::make('is_mandatory')->label('Mandatory')->inline(false)->helperText('Shows in the compliance matrix'),
            Select::make('department_id')->label('Mandatory for department')->placeholder('Everyone')
                ->options(fn () => Department::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')),
            TextInput::make('nqf_level')->label('NQF level')->numeric()->minValue(1)->maxValue(10),
            TextInput::make('saqa_id')->label('SAQA ID')->maxLength(20),
            Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            Textarea::make('description')->rows(2)->maxLength(2000)->columnSpanFull(),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with('department')->withCount('records'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable()->description(fn (Course $r) => collect([Course::CATEGORIES[$r->category] ?? null, $r->provider])->filter()->implode(' · ')),
                TextColumn::make('duration_hours')->label('Hours')->placeholder('—')->alignEnd(),
                TextColumn::make('cost_per_person')->label('Cost')->formatStateUsing(fn ($state) => $state ? Acc::money($state) : '—')->alignEnd(),
                TextColumn::make('validity_months')->label('Valid for')->formatStateUsing(fn ($state) => $state ? $state.' months' : 'No expiry'),
                IconColumn::make('is_mandatory')->label('Mandatory')->boolean(),
                TextColumn::make('department.name')->label('For')->placeholder('Everyone'),
                TextColumn::make('records_count')->label('Records')->alignEnd(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([EditAction::make()->modalWidth('4xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCourses::route('/')];
    }
}
