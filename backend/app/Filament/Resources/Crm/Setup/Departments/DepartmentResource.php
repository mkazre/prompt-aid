<?php

namespace App\Filament\Resources\Crm\Setup\Departments;

use App\Filament\Pages\Crm\DepartmentWorkspacePage;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Setup\Departments\Pages\ManageDepartments;
use App\Models\Crm\Department;
use App\Models\Crm\Lead;
use App\Models\Crm\Task;
use App\Services\Crm\Crm;
use App\Services\Crm\DepartmentService;
use BackedEnum;
use Filament\Actions\Action;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → CRM setup → Departments: the business-development workspaces, their types of business, head and officers. */
class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = Crm::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Departments';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'crm/setup/departments';

    public static function canViewAny(): bool
    {
        return DepartmentService::ready() && Crm::can('setup');
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return false; // switch it off instead; its leads and tasks keep their history
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            TextInput::make('name')->required()->maxLength(80),
            ColorPicker::make('color')->default('#257de0'),
            TextInput::make('description')->maxLength(255)->columnSpanFull(),
            Select::make('segments')->label('Types of business it looks after')->multiple()->options(Crm::SEGMENTS)->columnSpanFull()
                ->helperText('New leads of these types land in this department. A type can belong to one department only.'),
            Select::make('head_id')->label('Department head')->options(fn () => Crm::teamOptions())->searchable()
                ->helperText('Sees the workspace and resolves its escalations.'),
            Select::make('members')->label('Officers')->multiple()->options(fn () => Crm::teamOptions())->searchable(),
            Toggle::make('handles_onboarding')->label('Handles provider onboarding')->inline(false)
                ->helperText('Shows the provider verification queue in its workspace.'),
            Toggle::make('is_active')->label('Active')->default(true)->inline(false),
        ])]);
    }

    public static function fill(Department $d): array
    {
        return $d->only(['name', 'color', 'description', 'segments', 'head_id', 'handles_onboarding', 'is_active']) + ['members' => $d->members()->pluck('users.id')->all()];
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('head')->withCount('members'))
            ->defaultSort('sort')
            ->columns([
                ColorColumn::make('color')->label(''),
                TextColumn::make('name')->weight('bold')->searchable()->description(fn (Department $r) => $r->description),
                TextColumn::make('segments')->label('Types of business')->badge()->color('gray')
                    ->formatStateUsing(fn ($state) => Crm::SEGMENTS[$state] ?? $state)
                    ->placeholder(fn (Department $r) => $r->handles_onboarding ? 'Provider onboarding' : '—'),
                TextColumn::make('head.name')->label('Head')->placeholder('Not set'),
                TextColumn::make('members_count')->label('Officers')->alignEnd(),
                TextColumn::make('open_leads')->label('Open leads')->alignEnd()->state(fn (Department $r) => Lead::query()->open()->where('department_id', $r->id)->count()),
                TextColumn::make('open_tasks')->label('Open tasks')->alignEnd()->state(fn (Department $r) => Task::query()->open()->where('department_id', $r->id)->count()),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->recordActions([
                Action::make('open')->label('Workspace')->icon('heroicon-o-squares-2x2')->color('gray')
                    ->url(fn (Department $r) => DepartmentWorkspacePage::getUrl(['dept' => $r->id])),
                EditAction::make()->modalWidth('3xl')->fillForm(fn (Department $record) => self::fill($record))
                    ->using(fn (Department $record, array $data) => Acc::orHalt(fn () => app(DepartmentService::class)->save($record, $data, Auth::user()))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDepartments::route('/')];
    }
}
