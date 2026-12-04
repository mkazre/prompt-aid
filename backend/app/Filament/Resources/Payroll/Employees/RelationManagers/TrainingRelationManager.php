<?php

namespace App\Filament\Resources\Payroll\Employees\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Training\TrainingRecordResource;
use App\Filament\Support\TalentActions;
use App\Models\Hr\Course;
use App\Models\Hr\TrainingRecord;
use App\Services\Hr\TrainingService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Employee → Training: courses, certificates and what is still mandatory. */
class TrainingRelationManager extends RelationManager
{
    protected static string $relationship = 'trainingRecords';

    protected static ?string $title = 'Training';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Acc::can('hr');
    }

    public function table(Table $table): Table
    {
        $svc = fn () => app(TrainingService::class);

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('course'))
            ->defaultSort('updated_at', 'desc')
            ->description(function () use ($svc) {
                $missing = $svc()->mandatoryFor($this->getOwnerRecord())
                    ->filter(fn (Course $c) => ! in_array($svc()->statusFor($this->getOwnerRecord(), $c)['status'], ['ok', 'expiring'], true));

                return $missing->isEmpty() ? null : 'Mandatory training outstanding: '.$missing->pluck('name')->implode(', ').'.';
            })
            ->columns(TalentActions::trainingColumns(false))
            ->headerActions([
                Action::make('record')->label('Book / record training')->icon('heroicon-o-academic-cap')->modalWidth('3xl')
                    ->schema(fn () => [Select::make('course_id')->label('Course')->options(fn () => Course::options())->required()->searchable(),
                        ...TrainingRecordResource::recordForm(false)])
                    ->action(fn (array $data) => Acc::orHalt(fn () => $svc()->record([$this->getOwnerRecord()->id], Course::query()->findOrFail($data['course_id']), $data, Auth::user()), 'Saved')),
            ])
            ->recordActions([
                Action::make('verify')->label('Verify')->icon('heroicon-o-check-badge')->color('success')->requiresConfirmation()
                    ->visible(fn (TrainingRecord $record) => $record->self_reported && ! $record->verified_at)
                    ->action(fn (TrainingRecord $record) => $svc()->verify($record, Auth::user())),
                TalentActions::certificateAction(),
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->color('gray')->modalWidth('3xl')
                    ->modalHeading(fn (TrainingRecord $record) => $record->course->name)
                    ->fillForm(fn (TrainingRecord $record) => $record->only(['status', 'start_date', 'completed_on', 'expires_on', 'score', 'cost', 'certificate_path', 'certificate_name', 'notes']))
                    ->schema(fn () => TrainingRecordResource::recordForm(false))
                    ->action(fn (TrainingRecord $record, array $data) => Acc::orHalt(fn () => $svc()->update($record, $data), 'Saved')),
                \Filament\Actions\DeleteAction::make(),
            ]);
    }
}
