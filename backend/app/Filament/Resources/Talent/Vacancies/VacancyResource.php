<?php

namespace App\Filament\Resources\Talent\Vacancies;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Applicants\JobApplicationResource;
use App\Filament\Resources\Talent\Vacancies\Pages\ManageVacancies;
use App\Models\Accounting\Employee;
use App\Models\Hr\Department;
use App\Models\Hr\JobApplication;
use App\Models\Hr\Position;
use App\Models\Hr\Vacancy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff → People & talent → Vacancies: job openings, advertised on /careers while open. */
class VacancyResource extends Resource
{
    protected static ?string $model = Vacancy::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|UnitEnum|null $navigationGroup = Acc::TALENT_GROUP;

    protected static ?string $navigationLabel = 'Vacancies';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'people/vacancies';

    public static function canViewAny(): bool
    {
        return Acc::can('recruit');
    }

    public static function canCreate(): bool
    {
        return Acc::can('recruit');
    }

    public static function canEdit(Model $record): bool
    {
        return Acc::can('recruit');
    }

    public static function canDelete(Model $record): bool
    {
        return Acc::can('recruit') && ! $record->applications()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(3)->schema([
                TextInput::make('title')->label('Job title')->required()->maxLength(255)->columnSpan(2),
                Select::make('status')->options(Vacancy::STATUSES)->default('draft')->required()
                    ->helperText('Open + public = shown on the careers page.'),
                Select::make('position_id')->label('Position')->options(fn () => Position::query()->where('is_active', true)->orderBy('title')->pluck('title', 'id'))->searchable()->live()
                    ->afterStateUpdated(function ($state, Set $set) {
                        if ($p = Position::query()->find($state)) {
                            $set('department_id', $p->department_id);
                            $set('salary_min', $p->salary_min);
                            $set('salary_max', $p->salary_max);
                        }
                    }),
                Select::make('department_id')->label('Department')->options(fn () => Department::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))->searchable(),
                Select::make('hiring_manager_id')->label('Hiring manager')->searchable()
                    ->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->helperText('Sees the applicants and is told about new ones.'),
                Select::make('employment_type')->options(Employee::EMPLOYMENT_TYPES)->default('permanent')->required(),
                TextInput::make('location')->maxLength(255)->placeholder('e.g. Sandton, Johannesburg'),
                TextInput::make('openings')->label('Number of posts')->numeric()->minValue(1)->maxValue(500)->default(1)->required(),
                TextInput::make('salary_min')->label('Salary from (monthly)')->numeric()->minValue(0)->prefix('R'),
                TextInput::make('salary_max')->label('Salary to (monthly)')->numeric()->minValue(0)->prefix('R')->gte('salary_min'),
                DatePicker::make('closing_date')->label('Closing date')->native(false),
            ]),
            Section::make('Advert')->schema([
                Textarea::make('description')->label('About the role')->rows(6)->maxLength(10000),
                Textarea::make('requirements')->label('Requirements (one per line)')->rows(5)->maxLength(5000),
                Grid::make(3)->schema([
                    Toggle::make('is_public')->label('Show on the careers page')->default(true),
                    Toggle::make('show_salary')->label('Show the salary'),
                    Toggle::make('ee_preference')->label('Employment equity note')->helperText('"Preference will be given to candidates from designated groups."'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['department', 'hiringManager'])
            ->withCount(['applications', 'applications as active_count' => fn ($q2) => $q2->whereIn('stage', JobApplication::ACTIVE)]))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->weight('bold')->searchable()->description(fn (Vacancy $r) => $r->reference.($r->department ? ' · '.$r->department->name : '').($r->location ? ' · '.$r->location : '')),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Vacancy::STATUSES[$state] ?? $state)->color(fn ($state) => Vacancy::COLORS[$state] ?? 'gray')
                    ->description(fn (Vacancy $r) => $r->status === 'open' && $r->closing_date?->lt(now()->startOfDay()) ? 'Closing date passed' : null),
                TextColumn::make('applications_count')->label('Applicants')->alignEnd()
                    ->formatStateUsing(fn ($state, Vacancy $r) => $state.($r->active_count ? ' ('.$r->active_count.' active)' : '')),
                TextColumn::make('openings')->label('Posts')->alignEnd(),
                TextColumn::make('closing_date')->label('Closes')->date('j M Y')->placeholder('—')->sortable(),
                TextColumn::make('hiringManager.name')->label('Hiring manager')->placeholder('—')->toggleable(),
                IconColumn::make('is_public')->label('On careers page')->boolean(),
            ])
            ->filters([SelectFilter::make('status')->options(Vacancy::STATUSES)])
            ->recordActions([
                Action::make('applicants')->label('Applicants')->icon('heroicon-o-users')->color('primary')
                    ->url(fn (Vacancy $record) => JobApplicationResource::getUrl('index', ['filters' => ['vacancy_id' => ['value' => $record->id]]])),
                Action::make('advert')->label('View advert')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->visible(fn (Vacancy $record) => $record->isAcceptingApplications())
                    ->url(fn (Vacancy $record) => route('careers.show', $record->slug), shouldOpenInNewTab: true),
                EditAction::make()->modalWidth('5xl'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageVacancies::route('/')];
    }
}
