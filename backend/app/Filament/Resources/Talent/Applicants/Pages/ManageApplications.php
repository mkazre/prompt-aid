<?php

namespace App\Filament\Resources\Talent\Applicants\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Applicants\JobApplicationResource;
use App\Models\Accounting\Employee;
use App\Models\Hr\JobApplication;
use App\Models\Hr\Vacancy;
use App\Services\Hr\RecruitmentService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Facades\Auth;

class ManageApplications extends ManageRecords
{
    protected static string $resource = JobApplicationResource::class;

    public function getSubheading(): ?string
    {
        return 'Screen, interview, offer and hire. Interviewers record their scores in My workspace → My team. Hiring creates the employee record and starts onboarding.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')->label('Add applicant')->icon('heroicon-o-plus')->modalWidth('3xl')
                ->modalDescription('For a CV received by email, a referral or an agency.')
                ->schema([Grid::make(2)->schema([
                    Select::make('vacancy_id')->label('Vacancy')->required()->searchable()
                        ->options(fn () => Vacancy::query()->whereIn('status', ['open', 'on_hold', 'draft'])->orderByDesc('id')->get()->mapWithKeys(fn ($v) => [$v->id => $v->title.' ('.$v->reference.')'])),
                    Select::make('source')->options(JobApplication::SOURCES)->default('other')->required(),
                    TextInput::make('first_name')->required()->maxLength(255),
                    TextInput::make('last_name')->label('Surname')->required()->maxLength(255),
                    TextInput::make('email')->email()->required()->maxLength(255),
                    TextInput::make('phone')->tel()->maxLength(40),
                    TextInput::make('referred_by')->label('Referred by / agency')->maxLength(255),
                    TextInput::make('expected_salary')->label('Expected salary (monthly)')->numeric()->minValue(0)->prefix('R'),
                    Select::make('gender')->options(Employee::GENDERS),
                    Select::make('race')->options(Employee::RACES),
                    FileUpload::make('cv')->label('CV')->disk('local')->directory(RecruitmentService::CV_DIR)->visibility('private')->storeFileNamesIn('cv_name')
                        ->acceptedFileTypes(['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->maxSize(5120)->columnSpanFull(),
                    Textarea::make('notes')->rows(2)->maxLength(2000)->columnSpanFull(),
                    Toggle::make('popia_consent')->label('The applicant agreed that we may keep their CV and details for this recruitment (POPIA)')->accepted()->required()->columnSpanFull(),
                ])])
                ->action(function (array $data) {
                    $v = Vacancy::query()->findOrFail($data['vacancy_id']);
                    Acc::orHalt(function () use ($v, $data) {
                        $a = app(RecruitmentService::class)->capture($v, $data, $data['cv'] ?? null, Auth::user());
                        if (! empty($data['notes'])) {
                            $a->update(['notes' => $data['notes']]);
                        }
                    }, 'Applicant added');
                }),
        ];
    }
}
