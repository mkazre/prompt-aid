<?php

namespace App\Filament\Support;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Contact;
use App\Models\Crm\Milestone;
use App\Models\Crm\Project;
use App\Models\Crm\Task;
use App\Models\Crm\TaskComment;
use App\Models\Crm\TimeEntry;
use App\Services\Crm\Crm;
use App\Services\Crm\DepartmentService;
use App\Services\Crm\TaskService;
use App\Services\Crm\TimeService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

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
            Select::make('contact_id')->label('Customer')->options(fn () => Contact::options('customer'))->searchable()->live()
                ->visible(fn (Get $get) => ! $project && ! $get('project_id'))
                ->required(fn (Get $get) => ! $project && ! $get('project_id') && ! $get('department_id'))
                ->helperText(fn () => DepartmentService::ready() ? 'Or leave empty for an internal department task.' : null),
            Select::make('department_id')->label('Department')->live()
                ->options(fn (?Task $record) => self::departmentOptions() + ($record?->department ? [$record->department_id => $record->department->name] : []))
                ->visible(fn () => DepartmentService::ready())->placeholder('None'),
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

    /** Departments the current user may put work in. */
    public static function departmentOptions(): array
    {
        return DepartmentService::ready() ? DepartmentService::visibleTo(Auth::user())->pluck('name', 'id')->all() : [];
    }

    /** The discussion on a task: messages, files and system notes (escalations), oldest first. */
    public static function thread(Task $t): HtmlString
    {
        $rows = TaskComment::query()->where('task_id', $t->id)->with('user')->orderBy('id')->limit(300)->get();
        $esc = '';
        if ($t->escalation_status === 'open') {
            $esc = '<div style="border:1px solid rgba(208,33,28,.35);background:rgba(208,33,28,.06);border-radius:10px;padding:10px 12px;margin-bottom:12px;font-size:13px">'
                .'<b style="color:#D0211C">Escalated</b> · '.e(Task::ESCALATION_KINDS[$t->escalation_kind] ?? '').' · '.e($t->escalated_at?->format('j M H:i') ?? '')
                .'<div style="margin-top:4px">'.nl2br(e((string) $t->escalation_reason)).'</div></div>';
        }
        if ($rows->isEmpty()) {
            return new HtmlString($esc.'<div style="color:#6b7280;font-size:13px;padding:6px 0">No messages yet. Start the discussion below.</div>');
        }
        $html = $rows->map(function (TaskComment $c) {
            $file = $c->file_path ? '<div style="margin-top:6px"><a href="'.e(route('crm.task.file', $c->id)).'" target="_blank" rel="noopener" style="color:#257de0;text-decoration:underline;font-size:13px">📎 '.e($c->original_name ?: 'File').'</a></div>' : '';
            if (! $c->user_id) {
                return '<div style="font-size:12px;color:#6b7280;padding:6px 10px;border-left:3px solid #d1d5db;margin:8px 0">'.nl2br(e((string) $c->body)).' <span style="opacity:.7">· '.e($c->created_at->format('j M H:i')).'</span></div>';
            }
            $mine = $c->user_id === Auth::id();

            return '<div style="margin:8px 0;padding:8px 12px;border-radius:12px;'.($mine ? 'background:rgba(37,125,224,.08);margin-left:40px' : 'background:rgba(107,114,128,.08);margin-right:40px').'">'
                .'<div style="font-size:12px;color:#6b7280"><b style="color:inherit">'.e($c->user?->name ?? 'Former user').'</b> · '.e($c->created_at->format('j M H:i')).'</div>'
                .($c->body ? '<div style="font-size:14px;margin-top:2px;white-space:pre-wrap">'.e($c->body).'</div>' : '').$file.'</div>';
        })->implode('');

        return new HtmlString($esc.'<div style="max-height:380px;overflow-y:auto">'.$html.'</div>');
    }

    public static function taskFill(Task $t): array
    {
        return $t->only(['title', 'project_id', 'contact_id', 'department_id', 'milestone_id', 'assignee_id', 'priority', 'start_date', 'due_date', 'estimate_hours', 'is_billable', 'description']);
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
            Action::make('discuss')->label(fn (Task $record) => 'Discuss'.(($n = TaskComment::query()->where('task_id', $record->id)->whereNotNull('user_id')->count()) ? ' ('.$n.')' : ''))
                ->icon('heroicon-o-chat-bubble-left-right')->color('gray')->modalWidth('2xl')
                ->visible(fn (Task $record) => DepartmentService::ready() && TaskService::canDiscuss($record, Auth::user()))
                ->modalHeading(fn (Task $record) => $record->title)->modalDescription(fn (Task $record) => $record->context())
                ->modalSubmitActionLabel('Send')
                ->schema(fn (Task $record) => [
                    Placeholder::make('thread')->hiddenLabel()->content(self::thread($record)),
                    Textarea::make('body')->label('Message')->rows(3)->maxLength(5000),
                    FileUpload::make('file')->label('Attach a file')->disk(TaskService::FILE_DISK)->directory('crm-task-files/'.$record->id)->visibility('private')
                        ->storeFileNamesIn('original_name')->maxSize(10240)
                        ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'text/plain']),
                ])
                ->action(fn (Task $record, array $data) => Acc::orHalt(fn () => $svc()->comment($record, Auth::user(), $data['body'] ?? null, $data['file'] ?? null, $data['original_name'] ?? null), 'Sent')),
            Action::make('resolveEscalation')->label('Resolve')->icon('heroicon-o-check-badge')->color('danger')->modalWidth('xl')
                ->visible(fn (Task $record) => DepartmentService::ready() && TaskService::canResolve($record, Auth::user()))
                ->modalHeading(fn (Task $record) => 'Resolve escalation: '.$record->title)
                ->modalDescription(fn (Task $record) => (Task::ESCALATION_KINDS[$record->escalation_kind] ?? '').' — '.$record->escalation_reason)
                ->fillForm(fn (Task $record) => ['due_date' => $record->due_date?->toDateString(), 'assignee_id' => $record->assignee_id])
                ->schema([
                    Textarea::make('response')->label('Decision / help given')->required()->rows(3)->maxLength(3000),
                    Grid::make(2)->schema([
                        DatePicker::make('due_date')->label('New due date')->native(false)->minDate(now()->toDateString()),
                        Select::make('assignee_id')->label('Assigned to')->options(fn () => Crm::teamOptions())->searchable(),
                    ]),
                ])
                ->action(fn (Task $record, array $data) => Acc::orHalt(fn () => $svc()->resolve($record, Auth::user(), (string) $data['response'],
                    ($data['due_date'] ?? null) && $data['due_date'] !== $record->due_date?->toDateString() ? $data['due_date'] : null,
                    ! empty($data['assignee_id']) ? (int) $data['assignee_id'] : null), 'Escalation resolved')),
            Action::make('done')->label('Done')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (Task $record) => ! $record->isDone() && TaskService::canWork($record, Auth::user()))
                ->action(fn (Task $record) => Acc::orHalt(fn () => $svc()->move($record, 'done', null, Auth::user()), 'Task done')),
            ActionGroup::make([
                self::logTimeOnTask(),
                Action::make('escalate')->label('Escalate')->icon('heroicon-o-exclamation-triangle')->color('danger')->modalWidth('xl')
                    ->visible(fn (Task $record) => DepartmentService::ready() && ! $record->isDone() && $record->escalation_status !== 'open'
                        && (TaskService::canWork($record, Auth::user()) || $record->created_by === Auth::id()))
                    ->modalDescription('Management and the department head are told straight away.')
                    ->schema([
                        Select::make('kind')->label('What is the problem?')->options(collect(Task::ESCALATION_KINDS)->except('overdue')->all())->required(),
                        Textarea::make('reason')->label('Explain')->required()->rows(3)->maxLength(3000)->placeholder('What is holding it up and what do you need?'),
                    ])
                    ->action(fn (Task $record, array $data) => Acc::orHalt(fn () => $svc()->escalate($record, Auth::user(), (string) $data['kind'], (string) $data['reason']), 'Escalated')),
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
