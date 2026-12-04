<?php

namespace App\Filament\Support;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Contact;
use App\Models\Crm\Milestone;
use App\Models\Crm\Project;
use App\Models\Crm\Task;
use App\Models\Crm\TimeEntry;
use App\Services\Crm\Crm;
use App\Services\Crm\TaskService;
use App\Services\Crm\TimeService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Auth;

/** Shared task, time and timer pieces for the projects, tasks, board and timesheet screens. */
class CrmWorkUi
{
    public static function projectOptions(bool $openOnly = true): array
    {
        return Project::query()->when($openOnly, fn ($q) => $q->open())->with('customer')->orderBy('name')->get()
            ->mapWithKeys(fn (Project $p) => [$p->id => $p->number.' · '.$p->name.' ('.($p->customer?->name ?? '').')'])->all();
    }

    /** Projects the current user may log time on. */
    public static function myProjectOptions(): array
    {
        $u = Auth::user();

        return Project::query()->open()->with('customer')->orderBy('name')->get()
            ->filter(fn (Project $p) => TimeService::canLog($p, null, $u))
            ->mapWithKeys(fn (Project $p) => [$p->id => $p->number.' · '.$p->name])->all();
    }

    /** The task form. With $project set, the project is fixed (project page). */
    public static function taskSchema(?Project $project = null): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('title')->label('Task')->required()->maxLength(255)->columnSpanFull(),
            Select::make('project_id')->label('Project')->options(fn (?Task $record) => self::projectOptions() + ($record?->project ? [$record->project_id => $record->project->number.' · '.$record->project->name] : []))
                ->searchable()->live()->visible(! $project)->default(fn () => request()->integer('project') ?: null)
                ->helperText('Leave empty for a task for a customer without a project.'),
            Select::make('contact_id')->label('Customer')->options(fn () => Contact::options('customer'))->searchable()
                ->visible(fn (Get $get) => ! $project && ! $get('project_id'))->required(fn (Get $get) => ! $project && ! $get('project_id')),
            Select::make('milestone_id')->label('Milestone')
                ->options(fn (Get $get) => Milestone::query()->where('project_id', $project?->id ?? $get('project_id'))->orderBy('sort')->pluck('name', 'id')->all())
                ->visible(fn (Get $get) => (bool) ($project?->id ?? $get('project_id'))),
            Select::make('assignee_id')->label('Assigned to')->options(fn () => Crm::teamOptions())->searchable()->default(fn () => Auth::id()),
            Select::make('priority')->options(Task::PRIORITIES)->default('normal')->required(),
            DatePicker::make('start_date')->label('Start')->native(false),
            DatePicker::make('due_date')->label('Due')->native(false)->afterOrEqual('start_date'),
            TextInput::make('estimate_hours')->label('Estimate (hours)')->numeric()->minValue(0)->maxValue(10000),
            Toggle::make('is_billable')->label('Billable time')->default(true)->inline(false)
                ->visible(fn (Get $get) => ($project ?? Project::query()->find($get('project_id')))?->billing_type === 'hourly'),
            Textarea::make('description')->label('Details')->rows(3)->maxLength(5000)->columnSpanFull(),
        ])];
    }

    public static function taskFill(Task $t): array
    {
        return $t->only(['title', 'project_id', 'contact_id', 'milestone_id', 'assignee_id', 'priority', 'start_date', 'due_date', 'estimate_hours', 'is_billable', 'description']);
    }

    /** Form for logging time. $fixed: [projectId, taskId] when the screen already knows them. */
    public static function timeSchema(?array $fixed = null): array
    {
        return [Grid::make(2)->schema([
            Select::make('project_id')->label('Project')->options(fn () => self::myProjectOptions())->searchable()->required(! $fixed)->live()->visible(! $fixed),
            Select::make('task_id')->label('Task')->searchable()->visible(! $fixed || ! $fixed[1])
                ->options(fn (Get $get) => Task::query()->where('project_id', $fixed[0] ?? $get('project_id'))->open()->orderBy('title')->pluck('title', 'id')->all()),
            DatePicker::make('date')->required()->native(false)->default(now()->toDateString())->maxDate(now()),
            TextInput::make('time')->label('Time spent')->required()->placeholder('1:30, 1.5 or 90m')
                ->rule(fn () => fn ($a, $v, $fail) => TimeService::parse($v) ? null : $fail('Enter the time as 1:30, 1.5 or 90m.')),
            TextInput::make('note')->label('What did you do?')->maxLength(255)->columnSpanFull(),
            Toggle::make('is_billable')->label('Billable')->default(true)->inline(false),
        ])];
    }

    /** Form for starting a timer: project, optional task and note. */
    public static function timerSchema(): array
    {
        return [
            Select::make('project_id')->label('Project')->options(fn () => self::myProjectOptions())->searchable()->required()->live(),
            Select::make('task_id')->label('Task')->searchable()
                ->options(fn (Get $get) => Task::query()->where('project_id', $get('project_id'))->open()->orderBy('title')->pluck('title', 'id')->all()),
            TextInput::make('note')->label('What are you working on?')->maxLength(255),
        ];
    }

    /** "Log time" on a task row (table action). */
    public static function logTimeOnTask(string $name = 'logTime'): Action
    {
        return Action::make($name)->label('Log time')->icon('heroicon-o-clock')->color('gray')->modalWidth('xl')
            ->visible(fn (?Task $record = null) => $record && $record->project_id && TimeService::canLog($record->project, $record, Auth::user()))
            ->schema(self::timeSchema([0, 1]))
            ->action(fn (Task $record, array $data) => Acc::orHalt(fn () => app(TimeService::class)->log($data + ['task_id' => $record->id], Auth::user()), 'Time logged'));
    }

    /** Start / stop the timer on a task row. */
    public static function timerOnTask(): Action
    {
        $running = fn (Task $t) => TimeEntry::query()->where('task_id', $t->id)->where('user_id', Auth::id())->whereNotNull('started_at')->first();

        return Action::make('timer')
            ->label(fn (?Task $record = null) => $record && $running($record) ? 'Stop timer' : 'Start timer')
            ->icon(fn (?Task $record = null) => $record && $running($record) ? 'heroicon-o-stop-circle' : 'heroicon-o-play')
            ->color(fn (?Task $record = null) => $record && $running($record) ? 'danger' : 'gray')
            ->visible(fn (?Task $record = null) => $record && $record->project_id && ! $record->isDone() && TimeService::canLog($record->project, $record, Auth::user()))
            ->action(function (Task $record) use ($running) {
                if ($e = $running($record)) {
                    $e = Acc::orHalt(fn () => app(TimeService::class)->stop($e, Auth::user()));
                    if ($e) {
                        Notification::make()->success()->title('Timer stopped: '.TimeEntry::format($e->minutes).' logged')->send();
                    }

                    return;
                }
                if (Acc::orHalt(fn () => app(TimeService::class)->start(['task_id' => $record->id], Auth::user()))) {
                    Notification::make()->success()->title('Timer started on "'.$record->title.'"')->body('Any other timer you had running was stopped and saved.')->send();
                }
            });
    }

    /** Edit / move / delete for a task row. */
    public static function taskRowActions(?Project $project = null): array
    {
        $svc = fn () => app(TaskService::class);

        return [
            self::timerOnTask(),
            Action::make('done')->label('Done')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (Task $record) => ! $record->isDone() && TaskService::canWork($record, Auth::user()))
                ->action(fn (Task $record) => Acc::orHalt(fn () => $svc()->move($record, 'done', null, Auth::user()), 'Task done')),
            ActionGroup::make([
                self::logTimeOnTask(),
                Action::make('status')->label('Change status')->icon('heroicon-o-arrows-right-left')
                    ->visible(fn (Task $record) => TaskService::canWork($record, Auth::user()))
                    ->fillForm(fn (Task $record) => ['status' => $record->status])
                    ->schema([Select::make('status')->options(Task::STATUSES)->required()])
                    ->action(fn (Task $record, array $data) => Acc::orHalt(fn () => $svc()->move($record, $data['status'], null, Auth::user()), 'Saved')),
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->modalWidth('3xl')
                    ->visible(fn (Task $record) => Crm::can('manage') || $record->created_by === Auth::id())
                    ->fillForm(fn (Task $record) => self::taskFill($record))
                    ->schema(fn (Task $record) => self::taskSchema($project ?? null))
                    ->action(fn (Task $record, array $data) => Acc::orHalt(fn () => $svc()->save($record, $data + ($project ? ['project_id' => $project->id] : []), Auth::user()), 'Saved')),
                DeleteAction::make()->visible(fn (Task $record) => (Crm::can('manage') || $record->created_by === Auth::id()) && ! $record->timeEntries()->exists())
                    ->modalDescription('Tasks with logged time can\'t be deleted; mark them done instead.'),
            ])->label('More')->icon('heroicon-m-ellipsis-vertical'),
        ];
    }

    /** Header action on any work screen: shows and stops your running timer. */
    public static function runningTimerAction(): Action
    {
        $r = fn () => Auth::user() ? app(TimeService::class)->running(Auth::user()) : null;

        return Action::make('stopTimer')->color('danger')->icon('heroicon-o-stop-circle')
            ->label(fn () => ($e = $r()) ? 'Stop timer · '.TimeEntry::format((int) floor($e->started_at->diffInMinutes(now()))).' on '.mb_strimwidth($e->task?->title ?? $e->project?->name ?? '', 0, 28, '…') : 'Stop timer')
            ->visible(fn () => (bool) $r())
            ->action(function () use ($r) {
                if ($e = $r()) {
                    $e = Acc::orHalt(fn () => app(TimeService::class)->stop($e, Auth::user()));
                    if ($e) {
                        Notification::make()->success()->title(TimeEntry::format($e->minutes).' logged')->send();
                    }
                }
            });
    }
}
