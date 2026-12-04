<?php

namespace App\Filament\Pages\SelfService;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Talent\Applicants\JobApplicationResource;
use App\Filament\Support\TalentActions;
use App\Models\Accounting\Employee;
use App\Models\Hr\Goal;
use App\Models\Hr\Interview;
use App\Models\Hr\JobApplication;
use App\Models\Hr\Review;
use App\Models\Hr\Vacancy;
use App\Services\Hr\EssAccess;
use App\Services\Hr\PerformanceService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/**
 * My workspace → My team (managers, interviewers, hiring managers): review the people who report to me, set their goals,
 * record interview results and see the applicants for vacancies I'm hiring for.
 */
class MyTeam extends SelfServicePage implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'My team';

    protected static ?string $title = 'My team';

    protected static ?string $slug = 'me/team';

    protected static ?int $navigationSort = -35;

    #[Url]
    public string $tab = 'reviews';

    /** @return array<string,string> tabs this person has */
    public static function tabsFor(): array
    {
        $me = EssAccess::employee();
        $u = auth()->user();
        if (! $me || ! $u) {
            return [];
        }
        $manager = Employee::query()->where('manager_id', $me->id)->exists();

        return array_filter([
            'reviews' => $manager || Review::query()->where('reviewer_id', $me->id)->exists() ? 'Reviews' : null,
            'goals' => $manager ? 'Goals' : null,
            'interviews' => Interview::query()->where('interviewer_id', $u->id)->exists() ? 'Interviews' : null,
            'applicants' => Vacancy::query()->where('hiring_manager_id', $me->id)->exists() ? 'Applicants' : null,
        ]);
    }

    public static function canAccess(): bool
    {
        return parent::canAccess() && self::tabsFor() !== [];
    }

    /** @return array<string,int> */
    public static function counts(): array
    {
        $me = EssAccess::employee();
        $u = auth()->user();
        if (! $me || ! $u) {
            return [];
        }

        return [
            'reviews' => Review::query()->where('reviewer_id', $me->id)->where('status', 'manager')->whereHas('cycle', fn ($query) => $query->where('status', '!=', 'closed'))->count(),
            'interviews' => Interview::query()->where('interviewer_id', $u->id)->where('status', 'scheduled')->where('scheduled_at', '<=', now()->endOfDay())->count(),
            'applicants' => JobApplication::query()->where('stage', 'applied')->whereHas('vacancy', fn ($query) => $query->where('hiring_manager_id', $me->id))->count(),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canAccess()) {
            return null;
        }
        $n = array_sum(self::counts());

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function mount(): void
    {
        parent::mount();
        if (! array_key_exists($this->tab, self::tabsFor())) {
            $this->tab = array_key_first(self::tabsFor());
        }
    }

    public function updatedTab(): void
    {
        abort_unless(array_key_exists($this->tab, self::tabsFor()), 403);
        $this->resetTable();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('goal')->label('Set a goal')->icon('heroicon-o-flag')->modalWidth('3xl')
                ->visible(fn () => $this->tab === 'goals')
                ->schema(fn () => TalentActions::goalForm(null, Employee::query()->where('manager_id', $this->me()->id)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()))
                ->action(fn (array $data) => Acc::orHalt(fn () => app(PerformanceService::class)->saveGoal($data, null, Auth::user()), 'Goal saved')),
        ];
    }

    public function intro(): ?Htmlable
    {
        $tabs = self::tabsFor();

        return count($tabs) > 1 ? new HtmlString(self::tabsHtml($tabs, $this->tab, self::counts())) : null;
    }

    public function table(Table $table): Table
    {
        $me = $this->me();
        $uid = Auth::id();

        return match ($this->tab) {
            'goals' => $table->query(fn () => Goal::query()->whereIn('employee_id', Employee::query()->where('manager_id', $me->id)->pluck('id'))->with(['employee', 'cycle']))
                ->defaultSort('created_at', 'desc')->columns(TalentActions::goalColumns())->recordActions(TalentActions::goalActions())
                ->emptyStateHeading('No goals set')->emptyStateDescription('Use "Set a goal" for the people who report to you.'),
            'interviews' => $table->query(fn () => Interview::query()->where('interviewer_id', $uid)->with('application.vacancy'))
                ->defaultSort('scheduled_at', 'desc')
                ->columns([
                    TextColumn::make('scheduled_at')->label('When')->dateTime('D j M Y H:i')->sortable()->weight('bold'),
                    TextColumn::make('application.first_name')->label('Candidate')->formatStateUsing(fn ($state, Interview $r) => $r->application?->name)
                        ->description(fn (Interview $r) => $r->application?->vacancy?->title),
                    TextColumn::make('kind')->formatStateUsing(fn ($state, Interview $r) => (Interview::KINDS[$state] ?? $state).($r->location ? ' · '.$r->location : '')),
                    TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Interview::STATUSES[$state] ?? $state)->color(fn ($state) => Interview::COLORS[$state] ?? 'gray')
                        ->description(fn (Interview $r) => $r->status === 'done' ? $r->score.'/5 · '.(Interview::RECOMMENDATIONS[$r->recommendation] ?? '') : null),
                ])
                ->recordActions([
                    Action::make('cv')->label('CV')->icon('heroicon-o-document-text')->color('gray')->visible(fn (Interview $record) => (bool) $record->application?->cv_path)
                        ->url(fn (Interview $record) => TalentActions::fileUrl('cv', $record->application_id), shouldOpenInNewTab: true),
                    TalentActions::interviewFeedbackAction(),
                ])->emptyStateHeading('No interviews'),
            'applicants' => $table->query(fn () => JobApplication::query()->whereHas('vacancy', fn ($query) => $query->where('hiring_manager_id', $me->id))->with(['vacancy', 'interviews.interviewer']))
                ->defaultSort('created_at', 'desc')
                ->columns([
                    TextColumn::make('first_name')->label('Applicant')->weight('bold')->formatStateUsing(fn ($state, JobApplication $r) => $r->name)->description(fn (JobApplication $r) => $r->vacancy?->title),
                    TextColumn::make('stage')->badge()->formatStateUsing(fn ($state) => JobApplication::STAGES[$state] ?? $state)->color(fn ($state) => JobApplication::COLORS[$state] ?? 'gray'),
                    TextColumn::make('created_at')->label('Applied')->date('j M Y'),
                ])
                ->recordActions([
                    Action::make('view')->label('View')->icon('heroicon-o-eye')->color('gray')->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalHeading(fn (JobApplication $record) => $record->name)->modalContent(fn (JobApplication $record) => JobApplicationResource::detail($record)),
                    Action::make('cv')->label('CV')->icon('heroicon-o-document-text')->color('gray')->visible(fn (JobApplication $record) => (bool) $record->cv_path)
                        ->url(fn (JobApplication $record) => TalentActions::fileUrl('cv', $record->id), shouldOpenInNewTab: true),
                ])->emptyStateHeading('No applicants yet'),
            default => $table->query(fn () => Review::query()->where('reviewer_id', $me->id)->where('employee_id', '!=', $me->id)->with(['employee', 'cycle', 'reviewer']))
                ->defaultSort('created_at', 'desc')->columns(TalentActions::reviewColumns())->recordActions(TalentActions::reviewActions('manager'))
                ->emptyStateHeading('No reviews')->emptyStateDescription('Reviews appear here when HR launches a review cycle.'),
        };
    }
}
