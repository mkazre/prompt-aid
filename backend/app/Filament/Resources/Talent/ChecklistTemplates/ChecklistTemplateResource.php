<?php

namespace App\Filament\Resources\Talent\ChecklistTemplates;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\ChecklistTemplates\Pages\ManageChecklistTemplates;
use App\Models\Hr\Checklist;
use App\Models\Hr\ChecklistTemplate;
use App\Models\Hr\Department;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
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

/** Staff → Payroll setup → Checklist templates: the onboarding / offboarding task lists. */
class ChecklistTemplateResource extends Resource
{
    protected static ?string $model = ChecklistTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-duplicate';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_SETUP_GROUP;

    protected static ?string $navigationLabel = 'Checklist templates';

    protected static ?string $modelLabel = 'checklist template';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'people/checklist-templates';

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
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(4)->schema([
                TextInput::make('name')->required()->maxLength(255)->columnSpan(2),
                Select::make('kind')->options(ChecklistTemplate::KINDS)->required()->default('onboarding'),
                Select::make('department_id')->label('Only for department')->placeholder('Everyone')
                    ->options(fn () => Department::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')),
                Toggle::make('is_default')->label('Default')->helperText('Used automatically when hiring / terminating'),
                Toggle::make('is_active')->label('Active')->default(true),
            ]),
            Repeater::make('items')->relationship()->label('Tasks')->orderColumn('sort')->reorderable()->defaultItems(1)->addActionLabel('Add task')
                ->schema([Grid::make(12)->schema([
                    TextInput::make('title')->label('Task')->required()->maxLength(255)->columnSpan(6),
                    Select::make('assignee')->label('Who')->options(Checklist::ASSIGNEES)->required()->default('hr')->columnSpan(2),
                    TextInput::make('due_days')->label('Due (days)')->numeric()->default(0)->minValue(-365)->maxValue(365)->required()->columnSpan(2)
                        ->helperText('From start / last day; negative = before'),
                    Toggle::make('requires_upload')->label('Document')->columnSpan(2)->inline(false),
                    TextInput::make('description')->label('Instructions')->maxLength(1000)->columnSpanFull(),
                ])]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->withCount('items')->with('department'))
            ->columns([
                TextColumn::make('name')->weight('bold')->description(fn (ChecklistTemplate $r) => $r->department ? 'Only '.$r->department->name : null),
                TextColumn::make('kind')->formatStateUsing(fn ($state) => ChecklistTemplate::KINDS[$state] ?? $state)->badge()->color('gray'),
                TextColumn::make('items_count')->label('Tasks')->alignEnd(),
                IconColumn::make('is_default')->label('Default')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([EditAction::make()->modalWidth('5xl')->after(fn (ChecklistTemplate $record) => Pages\ManageChecklistTemplates::oneDefault($record))]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageChecklistTemplates::route('/')];
    }
}
