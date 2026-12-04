<?php

namespace App\Filament\Resources\Talent\Training\Pages;

use App\Filament\Pages\Talent\TrainingMatrixPage;
use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Training\TrainingRecordResource;
use App\Models\Hr\Course;
use App\Services\Hr\TalentCatalogue;
use App\Services\Hr\TrainingService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageTrainingRecords extends ManageRecords
{
    protected static string $resource = TrainingRecordResource::class;

    public function mount(): void
    {
        parent::mount();
        TalentCatalogue::ensure();
    }

    public function getSubheading(): ?string
    {
        return 'Book training or record what was done. Employees can add certificates from outside courses in My workspace → Training; verify them here.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('matrix')->label('Compliance matrix')->icon('heroicon-o-table-cells')->color('gray')->url(fn () => TrainingMatrixPage::getUrl()),
            Action::make('record')->label('Book / record training')->icon('heroicon-o-plus')->modalWidth('3xl')
                ->schema(fn () => TrainingRecordResource::recordForm(true))
                ->action(function (array $data) {
                    $course = Course::query()->findOrFail($data['course_id']);
                    $n = Acc::orHalt(fn () => app(TrainingService::class)->record($data['employee_ids'], $course, $data, Auth::user()));
                    \Filament\Notifications\Notification::make()->title('Saved for '.$n.' '.($n === 1 ? 'person' : 'people'))->success()->send();
                }),
        ];
    }
}
