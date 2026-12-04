<?php

namespace App\Filament\Resources\Talent\Cycles;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Cycles\Pages\ManageReviewCycles;
use App\Filament\Resources\Talent\Reviews\ReviewResource;
use App\Models\Accounting\Employee;
use App\Models\Hr\Department;
use App\Models\Hr\ReviewCycle;
use App\Services\Hr\PerformanceService;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → People & talent → Review cycles: annual / mid-year / probation reviews. */
class ReviewCycleResource extends Resource
{
    protected static ?string $model = ReviewCycle::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    protected static string|UnitEnum|null $navigationGroup = Acc::TALENT_GROUP;

    protected static ?string $navigationLabel = 'Review cycles';

    protected static ?string $modelLabel = 'review cycle';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'people/review-cycles';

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
        return Acc::can('hr') && $record->status !== 'closed';
    }

    public static function canDelete(Model $record): bool
    {
        return Acc::can('hr') && $record->status === 'draft' && ! $record->reviews()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(3)->schema([
            TextInput::make('name')->required()->maxLength(255)->placeholder('2026 annual review')->columnSpan(2),
            Select::make('kind')->options(ReviewCycle::KINDS)->required()->default('annual'),
            DatePicker::make('period_start')->label('Period from')->required()->native(false),
            DatePicker::make('period_end')->label('Period to')->required()->native(false)->afterOrEqual('period_start'),
            Toggle::make('self_review')->label('Employees score themselves first')->default(true)->inline(false),
            DatePicker::make('self_due')->label('Self-assessment due')->native(false),
            DatePicker::make('manager_due')->label('Manager reviews due')->native(false),
            Textarea::make('instructions')->label('Instructions for staff')->rows(2)->maxLength(2000)->columnSpanFull(),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->withCount(['reviews', 'reviews as done_count' => fn ($q2) => $q2->where('status', 'completed')]))
            ->defaultSort('period_end', 'desc')
            ->columns([
                TextColumn::make('name')->weight('bold')->description(fn (ReviewCycle $r) => (ReviewCycle::KINDS[$r->kind] ?? $r->kind).' · '.$r->period_start->format('j M Y').' – '.$r->period_end->format('j M Y')),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => ReviewCycle::STATUSES[$state] ?? $state)->color(fn ($state) => ReviewCycle::COLORS[$state] ?? 'gray'),
                TextColumn::make('reviews_count')->label('Completed')->formatStateUsing(fn ($state, ReviewCycle $r) => $r->done_count.' / '.$state)->alignEnd(),
                TextColumn::make('average')->label('Average')->state(fn (ReviewCycle $r) => app(PerformanceService::class)->distribution($r)['average'])
                    ->formatStateUsing(fn ($state) => $state !== null ? ReviewCycle::ratingLabel((float) $state) : '—'),
                TextColumn::make('manager_due')->label('Managers due')->date('j M Y')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('launch')->label(fn (ReviewCycle $record) => $record->status === 'draft' ? 'Launch' : 'Add people')->icon('heroicon-o-rocket-launch')->color('success')
                    ->visible(fn (ReviewCycle $record) => in_array($record->status, ['draft', 'open'], true))->modalWidth('2xl')
                    ->modalDescription('Creates a review for each person (their manager reviews them). Open goals that are not in a review yet join this one. Everyone is notified.')
                    ->fillForm(['who' => 'all'])
                    ->schema([
                        Select::make('who')->label('Who')->options(['all' => 'All active staff', 'department' => 'One department', 'people' => 'Chosen people'])->required()->live(),
                        Select::make('department_id')->label('Department')->options(fn () => Department::query()->orderBy('name')->pluck('name', 'id'))
                            ->visible(fn (Get $get) => $get('who') === 'department')->required(fn (Get $get) => $get('who') === 'department'),
                        Select::make('employee_ids')->label('People')->multiple()->searchable()->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                            ->visible(fn (Get $get) => $get('who') === 'people')->required(fn (Get $get) => $get('who') === 'people'),
                    ])
                    ->action(function (ReviewCycle $record, array $data) {
                        $ids = match ($data['who']) {
                            'department' => Employee::query()->where('is_active', true)->where('department_id', $data['department_id'])->pluck('id')->all(),
                            'people' => $data['employee_ids'] ?? [],
                            default => Employee::query()->where('is_active', true)->pluck('id')->all(),
                        };
                        $n = Acc::orHalt(fn () => app(PerformanceService::class)->launch($record, $ids, Auth::user()));
                        \Filament\Notifications\Notification::make()->title($n.' review'.($n === 1 ? '' : 's').' created')->success()->send();
                    }),
                Action::make('reviews')->label('Reviews')->icon('heroicon-o-clipboard-document-list')->color('primary')->visible(fn (ReviewCycle $record) => $record->status !== 'draft')
                    ->url(fn (ReviewCycle $record) => ReviewResource::getUrl('index', ['filters' => ['cycle_id' => ['value' => $record->id]]])),
                Action::make('calibrate')->label('Start calibration')->icon('heroicon-o-scale')->color('gray')->requiresConfirmation()->visible(fn (ReviewCycle $record) => $record->status === 'open')
                    ->modalDescription('Marks the cycle as in calibration. Managers can still send reviews; HR finalises each one.')
                    ->action(fn (ReviewCycle $record) => app(PerformanceService::class)->setCycleStatus($record, 'calibration')),
                Action::make('close')->label('Close')->icon('heroicon-o-lock-closed')->color('gray')->requiresConfirmation()->visible(fn (ReviewCycle $record) => in_array($record->status, ['open', 'calibration'], true))
                    ->modalDescription(fn (ReviewCycle $record) => ($n = $record->reviews()->where('status', '!=', 'completed')->count()) ? $n.' review(s) are not finished and will stay that way. Close anyway?' : 'All reviews are complete.')
                    ->action(fn (ReviewCycle $record) => app(PerformanceService::class)->setCycleStatus($record, 'closed')),
                Action::make('reopenCycle')->label('Re-open')->icon('heroicon-o-lock-open')->color('gray')->requiresConfirmation()->visible(fn (ReviewCycle $record) => $record->status === 'closed')
                    ->action(fn (ReviewCycle $record) => app(PerformanceService::class)->setCycleStatus($record, 'open')),
                EditAction::make()->modalWidth('3xl'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageReviewCycles::route('/')];
    }
}
