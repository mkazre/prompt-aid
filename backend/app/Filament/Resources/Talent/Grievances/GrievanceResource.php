<?php

namespace App\Filament\Resources\Talent\Grievances;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Grievances\Pages\ManageGrievances;
use App\Filament\Support\TalentActions;
use App\Models\Hr\Grievance;
use App\Services\Hr\DisciplineService;
use App\Services\Hr\EssAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → People & talent → Grievances (confidential: hr.cases). Never shows a grievance to the person it is about. */
class GrievanceResource extends Resource
{
    protected static ?string $model = Grievance::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|UnitEnum|null $navigationGroup = Acc::TALENT_GROUP;

    protected static ?string $navigationLabel = 'Grievances';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'people/grievances';

    public static function canViewAny(): bool
    {
        return Acc::can('cases');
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

    public static function getEloquentQuery(): Builder
    {
        $me = EssAccess::employee();

        return parent::getEloquentQuery()->when($me, fn ($query) => $query->where(fn ($q2) => $q2->whereNull('against_employee_id')->orWhere('against_employee_id', '!=', $me->id)));
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }
        $n = static::getEloquentQuery()->where('status', 'lodged')->count();

        return $n ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'against', 'handler']))
            ->defaultSort('created_at', 'desc')
            ->columns(TalentActions::grievanceColumns())
            ->filters([SelectFilter::make('status')->options(Grievance::STATUSES)])
            ->recordActions([
                Action::make('view')->label('View')->icon('heroicon-o-eye')->color('gray')->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalHeading(fn (Grievance $record) => $record->reference.' · '.$record->employee->name)
                    ->modalContent(fn (Grievance $record) => TalentActions::grievanceDetail($record)),
                Action::make('update')->label('Update')->icon('heroicon-o-pencil-square')->color('primary')
                    ->visible(fn (Grievance $record) => ! in_array($record->status, ['resolved', 'withdrawn'], true))
                    ->modalDescription('The employee is told about each change of status.')
                    ->fillForm(fn (Grievance $record) => ['status' => $record->status === 'lodged' ? 'investigating' : $record->status, 'resolution' => $record->resolution])
                    ->schema([Select::make('status')->options(Grievance::STATUSES)->required(),
                        Textarea::make('resolution')->label('Outcome / resolution (shown to the employee)')->rows(4)->maxLength(5000)])
                    ->action(fn (Grievance $record, array $data) => Acc::orHalt(fn () => app(DisciplineService::class)->updateGrievance($record, $data['status'], $data['resolution'] ?? null, Auth::user()), 'Grievance updated')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGrievances::route('/')];
    }
}
