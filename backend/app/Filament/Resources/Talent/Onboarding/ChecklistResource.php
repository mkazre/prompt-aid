<?php

namespace App\Filament\Resources\Talent\Onboarding;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Onboarding\Pages\ManageChecklists;
use App\Models\Accounting\Employee;
use App\Models\Hr\Checklist;
use App\Models\Hr\ChecklistTemplate;
use App\Services\Hr\OnboardingService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → People & talent → Onboarding: new starters' and leavers' checklists, with progress. */
class ChecklistResource extends Resource
{
    protected static ?string $model = Checklist::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = Acc::TALENT_GROUP;

    protected static ?string $navigationLabel = 'Onboarding & offboarding';

    protected static ?string $modelLabel = 'checklist';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'people/onboarding';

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

    public static function startForm(?int $employeeId = null, ?string $kind = null): array
    {
        return [Grid::make(2)->schema([
            Select::make('employee_id')->label('Employee')->required()->searchable()->visible($employeeId === null)
                ->options(fn () => Employee::query()->orderBy('name')->pluck('name', 'id')),
            Select::make('template_id')->label('Checklist')->required()
                ->options(fn () => $kind ? ChecklistTemplate::options($kind) : ChecklistTemplate::query()->where('is_active', true)->orderBy('kind')->orderBy('name')->get()
                    ->mapWithKeys(fn ($t) => [$t->id => $t->name.' ('.$t->kind.')'])->all()),
            DatePicker::make('anchor_date')->label($kind === 'offboarding' ? 'Last working day' : 'Start date (or last day for offboarding)')->required()->native(false)
                ->helperText('Task due dates count from this date.'),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'tasks']))
            ->defaultSort('anchor_date', 'desc')
            ->columns([
                TextColumn::make('employee.name')->label('Employee')->weight('bold')->searchable()->description(fn (Checklist $r) => $r->title),
                TextColumn::make('kind')->badge()->color(fn ($state) => $state === 'onboarding' ? 'success' : 'gray')->formatStateUsing(fn ($state) => ucfirst($state)),
                TextColumn::make('anchor_date')->label(fn () => 'Start / last day')->date('j M Y')->sortable(),
                TextColumn::make('progress')->label('Progress')->state(fn (Checklist $r) => $r->progress())
                    ->formatStateUsing(fn ($state, Checklist $r) => ($p = $r->progress())['done'].' / '.$p['total'].($p['overdue'] ? ' · '.$p['overdue'].' overdue' : ''))
                    ->color(fn (Checklist $r) => $r->progress()['overdue'] ? 'danger' : null),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Checklist::STATUSES[$state] ?? $state)->color(fn ($state) => Checklist::COLORS[$state] ?? 'gray'),
            ])
            ->filters([
                SelectFilter::make('status')->options(Checklist::STATUSES)->default('open'),
                SelectFilter::make('kind')->options(['onboarding' => 'Onboarding', 'offboarding' => 'Offboarding']),
            ])
            ->recordActions([
                Action::make('tasks')->label('Tasks')->icon('heroicon-o-list-bullet')->color('primary')
                    ->url(fn (Checklist $record) => ChecklistTaskResource::getUrl('index', ['filters' => ['checklist_id' => ['value' => $record->id], 'open' => ['isActive' => false]]])),
                Action::make('addTask')->label('Add task')->icon('heroicon-o-plus')->color('gray')->visible(fn (Checklist $record) => $record->status === 'open')
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                        Select::make('assignee')->label('Who')->options(Checklist::ASSIGNEES)->default('hr')->required(),
                        DatePicker::make('due_date')->label('Due')->native(false),
                        Textarea::make('description')->rows(2)->maxLength(1000)->columnSpanFull(),
                        Toggle::make('requires_upload')->label('Needs a document'),
                    ])])
                    ->action(fn (Checklist $record, array $data) => Acc::orHalt(fn () => app(OnboardingService::class)->addTask($record, $data), 'Task added')),
                Action::make('cancel')->label('Cancel')->icon('heroicon-o-x-mark')->color('gray')->requiresConfirmation()->visible(fn (Checklist $record) => $record->status === 'open')
                    ->action(fn (Checklist $record) => app(OnboardingService::class)->cancel($record)),
            ]);
    }

    public static function startAction(?callable $employee = null, ?string $kind = null): Action
    {
        return Action::make('start'.($kind ? ucfirst($kind) : ''))->label($kind === 'offboarding' ? 'Start offboarding' : ($kind ? 'Start onboarding' : 'Start a checklist'))
            ->icon('heroicon-o-clipboard-document-check')->modalWidth('2xl')
            ->fillForm(function () use ($employee, $kind) {
                $e = $employee ? $employee() : null;

                return ['template_id' => $kind ? ChecklistTemplate::defaultFor($kind, $e?->department_id)?->id : null,
                    'anchor_date' => $kind === 'offboarding' ? ($e?->end_date?->toDateString() ?? now()->toDateString()) : ($e?->start_date?->toDateString() ?? now()->toDateString())];
            })
            ->schema(fn () => self::startForm($employee ? $employee()->id : null, $kind))
            ->action(function (array $data) use ($employee) {
                $e = $employee ? $employee() : Employee::query()->findOrFail($data['employee_id']);
                Acc::orHalt(fn () => app(OnboardingService::class)->start($e, ChecklistTemplate::query()->findOrFail($data['template_id']), $data['anchor_date'], Auth::user()), 'Checklist started');
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageChecklists::route('/')];
    }
}
