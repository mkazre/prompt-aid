<?php

namespace App\Filament\Resources\Talent\Applicants;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Employees\EmployeeResource;
use App\Filament\Resources\Talent\Applicants\Pages\ManageApplications;
use App\Filament\Support\TalentActions;
use App\Models\Accounting\Employee;
use App\Models\Hr\ChecklistTemplate;
use App\Models\Hr\Interview;
use App\Models\Hr\JobApplication;
use App\Models\Hr\ReviewCycle;
use App\Models\Hr\Vacancy;
use App\Models\User;
use App\Services\Hr\EssAccess;
use App\Services\Hr\RecruitmentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Staff → People & talent → Applicants: the hiring pipeline (screen, interview, offer, hire or decline). */
class JobApplicationResource extends Resource
{
    protected static ?string $model = JobApplication::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-plus';

    protected static string|UnitEnum|null $navigationGroup = Acc::TALENT_GROUP;

    protected static ?string $navigationLabel = 'Applicants';

    protected static ?string $modelLabel = 'applicant';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'people/applicants';

    public static function canViewAny(): bool
    {
        return Acc::can('recruit');
    }

    public static function canCreate(): bool
    {
        return false; // "Add applicant" action (CV upload, duplicate check)
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }
        $n = JobApplication::query()->where('stage', 'applied')->count();

        return $n ? (string) $n : null;
    }

    public static function interviewerOptions(): array
    {
        return User::query()->where('status', 'active')->whereNotIn('role', EssAccess::NON_STAFF_ROLES)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['vacancy', 'interviews', 'employee']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('first_name')->label('Applicant')->weight('bold')->searchable(['first_name', 'last_name', 'email'])
                    ->formatStateUsing(fn ($state, JobApplication $r) => $r->name)
                    ->description(fn (JobApplication $r) => collect([$r->email, $r->phone])->filter()->implode(' · ')),
                TextColumn::make('vacancy.title')->label('Vacancy')->description(fn (JobApplication $r) => $r->vacancy?->reference),
                TextColumn::make('stage')->badge()->formatStateUsing(fn ($state) => JobApplication::STAGES[$state] ?? $state)->color(fn ($state) => JobApplication::COLORS[$state] ?? 'gray')
                    ->description(fn (JobApplication $r) => $r->stage === 'rejected' ? $r->rejection_reason : ($r->stage === 'offer' ? ($r->offer_accepted_at ? 'Accepted' : 'Offer sent') : null)),
                TextColumn::make('rating')->label('Rating')->formatStateUsing(fn ($state) => $state ? str_repeat('★', (int) $state).str_repeat('☆', 5 - (int) $state) : null)->placeholder('—'),
                TextColumn::make('interviews')->label('Interviews')->formatStateUsing(fn ($state, JobApplication $r) => self::interviewSummary($r))->html()->placeholder('—'),
                TextColumn::make('expected_salary')->label('Expects')->formatStateUsing(fn ($state) => $state ? Acc::money($state) : null)->placeholder('—')->alignEnd()->toggleable(),
                TextColumn::make('source')->formatStateUsing(fn ($state) => JobApplication::SOURCES[$state] ?? $state)->toggleable(),
                TextColumn::make('created_at')->label('Applied')->date('j M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('vacancy_id')->label('Vacancy')->options(fn () => Vacancy::query()->orderByDesc('id')->get()->mapWithKeys(fn ($v) => [$v->id => $v->title.' ('.$v->reference.')']))->searchable(),
                SelectFilter::make('stage')->multiple()->options(JobApplication::STAGES)->default(JobApplication::ACTIVE),
                SelectFilter::make('source')->options(JobApplication::SOURCES),
            ])
            ->recordActions(self::actions());
    }

    private static function interviewSummary(JobApplication $r): ?string
    {
        if ($r->interviews->isEmpty()) {
            return null;
        }

        return $r->interviews->map(fn (Interview $i) => e($i->scheduled_at->format('j M H:i')).' · '
            .($i->status === 'done' ? '<b>'.$i->score.'/5 '.e(Interview::RECOMMENDATIONS[$i->recommendation] ?? '').'</b>' : e(Interview::STATUSES[$i->status])))->implode('<br>');
    }

    public static function detail(JobApplication $a): HtmlString
    {
        $row = fn ($k, $v) => $v !== null && $v !== '' ? '<tr><td style="padding:5px 8px;color:#6b7280;width:32%;vertical-align:top">'.$k.'</td><td style="padding:5px 8px;white-space:pre-line">'.$v.'</td></tr>' : '';
        $iv = $a->interviews->map(fn (Interview $i) => '<div style="border:1px solid rgba(127,127,127,.18);border-radius:10px;padding:8px 10px;margin-top:6px"><b>'.e($i->scheduled_at->format('D j M Y H:i'))
            .'</b> · '.e(Interview::KINDS[$i->kind] ?? $i->kind).($i->interviewer ? ' · '.e($i->interviewer->name) : '').($i->panel ? ' · '.e($i->panel) : '').' · '.e(Interview::STATUSES[$i->status])
            .($i->status === 'done' ? '<br>Score <b>'.$i->score.'/5</b> · '.e(Interview::RECOMMENDATIONS[$i->recommendation] ?? '').($i->feedback ? '<br><i style="white-space:pre-line">'.e($i->feedback).'</i>' : '') : '').'</div>')->implode('');
        $cv = $a->cv_path ? '<a href="'.e(TalentActions::fileUrl('cv', $a->id)).'" target="_blank" style="color:#D0211C;font-weight:700">'.e($a->cv_name ?: 'Open CV').'</a>' : null;

        return new HtmlString('<table style="width:100%;font-size:13px;border-collapse:collapse">'
            .$row('Vacancy', e($a->vacancy->title.' ('.$a->vacancy->reference.')'))
            .$row('Stage', e(JobApplication::STAGES[$a->stage] ?? $a->stage).($a->rejection_reason ? ' · '.e($a->rejection_reason) : ''))
            .$row('Email / phone', e(collect([$a->email, $a->phone])->filter()->implode(' · ')))
            .$row('ID number', e((string) $a->id_number))
            .$row('Lives in', e((string) $a->location))
            .$row('Current job', e(collect([$a->current_title, $a->current_employer])->filter()->implode(' at ')))
            .$row('Expected salary', $a->expected_salary ? Acc::money($a->expected_salary) : null)
            .$row('Notice period', e((string) $a->notice_period))
            .$row('EE details', e(collect([Employee::GENDERS[$a->gender] ?? null, Employee::RACES[$a->race] ?? null, $a->has_disability ? 'disability' : null])->filter()->implode(' · ')))
            .$row('Source', e((JobApplication::SOURCES[$a->source] ?? $a->source).($a->referred_by ? ' (referred by '.$a->referred_by.')' : '')))
            .$row('CV', $cv)
            .$row('Offer', $a->offer_salary ? Acc::money($a->offer_salary).' from '.$a->offer_start_date?->format('j M Y').($a->offer_accepted_at ? ' · accepted '.$a->offer_accepted_at->format('j M Y') : '') : null)
            .$row('POPIA', $a->popia_consent_at ? 'Consent '.$a->popia_consent_at->format('j M Y').($a->retain_until ? ' · kept until '.$a->retain_until->format('j M Y') : '') : 'No consent recorded')
            .$row('Cover letter', e((string) $a->cover_letter))
            .$row('Notes', e((string) $a->notes))
            .'</table>'.($iv ? '<div style="margin-top:12px;font-weight:700">Interviews</div>'.$iv : ''));
    }

    public static function actions(): array
    {
        $svc = fn () => app(RecruitmentService::class);
        $open = fn (JobApplication $r) => in_array($r->stage, JobApplication::ACTIVE, true) && ! $r->anonymised_at;

        return [
            Action::make('view')->label('View')->icon('heroicon-o-eye')->color('gray')->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalHeading(fn (JobApplication $record) => $record->name)->modalContent(fn (JobApplication $record) => self::detail($record)),
            Action::make('cv')->label('CV')->icon('heroicon-o-document-text')->color('gray')->visible(fn (JobApplication $record) => (bool) $record->cv_path)
                ->url(fn (JobApplication $record) => TalentActions::fileUrl('cv', $record->id), shouldOpenInNewTab: true),
            ActionGroup::make([
                Action::make('update')->label('Move / rate')->icon('heroicon-o-arrows-right-left')->visible($open)
                    ->fillForm(fn (JobApplication $record) => ['stage' => $record->stage, 'rating' => $record->rating])
                    ->schema([Grid::make(2)->schema([
                        Select::make('stage')->options(collect(JobApplication::STAGES)->only(['applied', 'screening', 'interview', 'withdrawn'])->all())->required(),
                        Select::make('rating')->label('Rating')->options([1 => '★', 2 => '★★', 3 => '★★★', 4 => '★★★★', 5 => '★★★★★']),
                        TextInput::make('note')->label('Note')->maxLength(500)->columnSpanFull(),
                    ])])
                    ->action(function (JobApplication $record, array $data) use ($svc) {
                        Acc::orHalt(function () use ($record, $data, $svc) {
                            $record->update(['rating' => $data['rating'] ?? null]);
                            if ($data['stage'] !== $record->stage || ! empty($data['note'])) {
                                $svc()->moveTo($record, $data['stage'], Auth::user(), $data['note'] ?? null);
                            }
                        }, 'Saved');
                    }),
                Action::make('interview')->label('Schedule interview')->icon('heroicon-o-calendar')->visible($open)->modalWidth('2xl')
                    ->schema([Grid::make(2)->schema([
                        DateTimePicker::make('scheduled_at')->label('When')->required()->native(false)->seconds(false)->minDate(now()->startOfDay()),
                        Select::make('duration_min')->label('Length')->options([30 => '30 minutes', 45 => '45 minutes', 60 => '1 hour', 90 => '1½ hours', 120 => '2 hours'])->default(60)->required(),
                        Select::make('kind')->label('Type')->options(Interview::KINDS)->default('in_person')->required(),
                        TextInput::make('location')->label('Where / meeting link')->maxLength(255),
                        Select::make('interviewer_id')->label('Interviewer')->options(fn () => self::interviewerOptions())->searchable()
                            ->helperText('Gets a notification and records the result in My workspace → My team.'),
                        TextInput::make('panel')->label('Panel (others)')->maxLength(255),
                    ])])
                    ->action(fn (JobApplication $record, array $data) => Acc::orHalt(fn () => $svc()->scheduleInterview($record, $data, Auth::user()), 'Interview scheduled')),
                Action::make('result')->label('Record interview result')->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->visible(fn (JobApplication $record) => $record->interviews->isNotEmpty() && ! $record->anonymised_at)->modalWidth('2xl')
                    ->fillForm(fn (JobApplication $record) => ['interview_id' => $record->interviews->firstWhere('status', 'scheduled')?->id ?? $record->interviews->last()?->id, 'status' => 'done'])
                    ->schema(fn (JobApplication $record) => [Select::make('interview_id')->label('Interview')->required()
                        ->options($record->interviews->mapWithKeys(fn ($i) => [$i->id => $i->scheduled_at->format('D j M H:i').' · '.(Interview::STATUSES[$i->status] ?? $i->status)])->all()),
                        ...TalentActions::interviewFeedbackSchema()])
                    ->action(function (JobApplication $record, array $data) use ($svc) {
                        $i = $record->interviews->firstWhere('id', (int) $data['interview_id']);
                        Acc::orHalt(fn () => $svc()->recordFeedback($i, $data, Auth::user()), 'Interview result saved');
                    }),
                Action::make('offer')->label('Make offer')->icon('heroicon-o-document-check')->visible($open)
                    ->fillForm(fn (JobApplication $record) => ['offer_salary' => $record->offer_salary ?? $record->vacancy->salary_max ?? $record->expected_salary,
                        'offer_start_date' => $record->offer_start_date?->toDateString() ?? now()->addMonth()->startOfMonth()->toDateString()])
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('offer_salary')->label('Salary (monthly)')->numeric()->minValue(1)->prefix('R')->required(),
                        DatePicker::make('offer_start_date')->label('Start date')->required()->native(false),
                    ])])
                    ->action(fn (JobApplication $record, array $data) => Acc::orHalt(fn () => $svc()->makeOffer($record, $data, Auth::user()), 'Offer recorded: print the offer letter from the menu')),
                Action::make('letter')->label('Offer letter')->icon('heroicon-o-printer')->visible(fn (JobApplication $record) => (bool) $record->offer_salary && ! $record->anonymised_at)
                    ->url(fn (JobApplication $record) => route('hr.print.offer', ['application' => $record->id]), shouldOpenInNewTab: true),
                Action::make('accepted')->label('Offer accepted')->icon('heroicon-o-hand-thumb-up')->color('success')->requiresConfirmation()
                    ->visible(fn (JobApplication $record) => $record->stage === 'offer' && ! $record->offer_accepted_at)
                    ->action(fn (JobApplication $record) => Acc::orHalt(fn () => $svc()->offerAccepted($record, Auth::user()), 'Offer accepted')),
                Action::make('hire')->label('Hire')->icon('heroicon-o-user-plus')->color('success')->modalWidth('2xl')
                    ->visible(fn (JobApplication $record) => $open($record) && Acc::can('payroll'))
                    ->modalDescription('Creates the employee record (you can complete it afterwards), closes the vacancy when all posts are filled and starts onboarding.')
                    ->fillForm(fn (JobApplication $record) => ['start_date' => $record->offer_start_date?->toDateString(), 'basic_salary' => $record->offer_salary,
                        'employee_number' => 'E'.str_pad((string) ((int) Employee::query()->max('id') + 1), 3, '0', STR_PAD_LEFT), 'pay_frequency' => 'monthly',
                        'manager_id' => $record->vacancy->hiring_manager_id, 'template_id' => ChecklistTemplate::defaultFor('onboarding', $record->vacancy->department_id)?->id])
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('employee_number')->label('Employee no.')->required()->maxLength(20),
                        DatePicker::make('start_date')->label('Start date')->required()->native(false),
                        TextInput::make('basic_salary')->label('Basic salary per pay period')->numeric()->minValue(0)->prefix('R')->required(),
                        Select::make('pay_frequency')->options(Employee::FREQUENCIES)->required(),
                        Select::make('manager_id')->label('Reports to')->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))->searchable(),
                        Select::make('template_id')->label('Onboarding checklist')->options(fn () => ChecklistTemplate::options('onboarding'))->placeholder('No checklist'),
                    ])])
                    ->action(function (JobApplication $record, array $data, $livewire) use ($svc) {
                        $e = Acc::orHalt(fn () => $svc()->hire($record, $data + ['template_id' => $data['template_id'] ?? null], Auth::user()), 'Hired: '.$record->name);
                        $livewire->redirect(EmployeeResource::getUrl('edit', ['record' => $e]));
                    }),
                Action::make('reject')->label('Not successful')->icon('heroicon-o-x-mark')->color('danger')->visible($open)
                    ->modalDescription('Their details are kept for the retention period in Payroll settings (POPIA) and then removed automatically.')
                    ->schema([Select::make('reason')->options(array_combine(JobApplication::REJECTION_REASONS, JobApplication::REJECTION_REASONS) + ['other' => 'Other…'])->required()->live(),
                        TextInput::make('other')->label('Reason')->required()->maxLength(250)->visible(fn (Get $get) => $get('reason') === 'other')])
                    ->action(fn (JobApplication $record, array $data) => Acc::orHalt(fn () => $svc()->reject($record, $data['reason'] === 'other' ? $data['other'] : $data['reason'], Auth::user()), 'Marked not successful')),
                Action::make('reopen')->label('Re-open')->icon('heroicon-o-arrow-uturn-left')->requiresConfirmation()
                    ->visible(fn (JobApplication $record) => in_array($record->stage, ['rejected', 'withdrawn'], true) && ! $record->anonymised_at)
                    ->action(fn (JobApplication $record) => Acc::orHalt(fn () => $svc()->moveTo($record, 'screening', Auth::user(), 'Re-opened'), 'Re-opened')),
                Action::make('employee')->label('Employee record')->icon('heroicon-o-identification')
                    ->visible(fn (JobApplication $record) => $record->employee_id && Acc::can('payroll'))
                    ->url(fn (JobApplication $record) => EmployeeResource::getUrl('edit', ['record' => $record->employee_id])),
            ])->label('Actions')->button()->color('gray'),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageApplications::route('/')];
    }
}
