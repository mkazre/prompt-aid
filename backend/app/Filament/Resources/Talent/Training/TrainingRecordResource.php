<?php

namespace App\Filament\Resources\Talent\Training;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Training\Pages\ManageTrainingRecords;
use App\Filament\Support\TalentActions;
use App\Models\Accounting\Employee;
use App\Models\Hr\Course;
use App\Models\Hr\TrainingRecord;
use App\Services\Hr\TrainingService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → People & talent → Training: who did which course, certificates and expiry, spend. */
class TrainingRecordResource extends Resource
{
    protected static ?string $model = TrainingRecord::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static string|UnitEnum|null $navigationGroup = Acc::TALENT_GROUP;

    protected static ?string $navigationLabel = 'Training';

    protected static ?string $modelLabel = 'training record';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'people/training';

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
        return Acc::can('hr');
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }
        $n = TrainingRecord::query()->where('self_reported', true)->whereNull('verified_at')->count();

        return $n ? (string) $n : null;
    }

    /** @param  bool  $many  pick several people (new booking) */
    public static function recordForm(bool $many = true): array
    {
        return [Grid::make(2)->schema([
            Select::make('employee_ids')->label('People')->multiple()->searchable()->required()->visible($many)->columnSpanFull()
                ->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')),
            Select::make('course_id')->label('Course')->options(fn () => Course::options())->required()->searchable()->visible($many),
            Select::make('status')->options(TrainingRecord::STATUSES)->default('completed')->required()->live(),
            DatePicker::make('start_date')->label('Date / start')->native(false),
            DatePicker::make('completed_on')->label('Completed on')->native(false)->maxDate(now())
                ->visible(fn (Get $get) => in_array($get('status'), ['completed', 'failed'], true))->required(fn (Get $get) => $get('status') === 'completed'),
            DatePicker::make('expires_on')->label('Certificate expires')->native(false)->helperText('Blank = from the course validity')
                ->visible(fn (Get $get) => $get('status') === 'completed'),
            TextInput::make('score')->label('Score / mark')->numeric()->minValue(0)->maxValue(100),
            TextInput::make('cost')->label('Cost per person')->numeric()->minValue(0)->prefix('R')->helperText('Blank = the course cost'),
            TalentActions::certificateUpload()->visible(! $many)->columnSpanFull(),
            Textarea::make('notes')->rows(2)->maxLength(2000)->columnSpanFull(),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'course']))
            ->defaultSort('updated_at', 'desc')
            ->columns(TalentActions::trainingColumns())
            ->filters([
                SelectFilter::make('course_id')->label('Course')->options(fn () => Course::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('employee_id')->label('Employee')->options(fn () => Employee::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('status')->options(TrainingRecord::STATUSES),
                Filter::make('unverified')->label('Waiting for verification')->query(fn (Builder $query) => $query->where('self_reported', true)->whereNull('verified_at')),
                Filter::make('expiring')->label('Expired / expiring in 60 days')
                    ->query(fn (Builder $query) => $query->where('status', 'completed')->whereDate('expires_on', '<=', now()->addDays(TrainingService::EXPIRING_DAYS)->toDateString())),
            ])
            ->recordActions([
                Action::make('verify')->label('Verify')->icon('heroicon-o-check-badge')->color('success')->requiresConfirmation()
                    ->visible(fn (TrainingRecord $record) => $record->self_reported && ! $record->verified_at)
                    ->modalDescription('Check the certificate first (open it with "Certificate").')
                    ->action(fn (TrainingRecord $record) => app(TrainingService::class)->verify($record, Auth::user())),
                TalentActions::certificateAction(),
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->color('gray')->modalWidth('3xl')
                    ->modalHeading(fn (TrainingRecord $record) => $record->course->name.' · '.$record->employee->name)
                    ->fillForm(fn (TrainingRecord $record) => $record->only(['status', 'start_date', 'completed_on', 'expires_on', 'score', 'cost', 'certificate_path', 'certificate_name', 'notes']))
                    ->schema(fn () => self::recordForm(false))
                    ->action(fn (TrainingRecord $record, array $data) => Acc::orHalt(fn () => app(TrainingService::class)->update($record, $data), 'Saved')),
                \Filament\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTrainingRecords::route('/')];
    }
}
