<?php

namespace App\Filament\Support;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\Employee;
use App\Models\Hr\ChecklistTask;
use App\Models\Hr\Course;
use App\Models\Hr\DisciplinaryCase;
use App\Models\Hr\Goal;
use App\Models\Hr\Grievance;
use App\Models\Hr\Interview;
use App\Models\Hr\Review;
use App\Models\Hr\ReviewCycle;
use App\Models\Hr\TrainingRecord;
use App\Services\Hr\DisciplineService;
use App\Services\Hr\EssAccess;
use App\Services\Hr\OnboardingService;
use App\Services\Hr\PerformanceService;
use App\Services\Hr\RecruitmentService;
use App\Services\Hr\TrainingService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/**
 * Columns, forms and actions for onboarding tasks, goals and reviews, training, interviews, discipline and grievances,
 * shared by My workspace, My team and the People & talent screens so the rules are the same everywhere.
 */
class TalentActions
{
    public const FILE_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/heic', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

    public static function fileUrl(string $kind, int $id): string
    {
        return route('ess.file', ['kind' => $kind, 'id' => $id]);
    }

    private static function muted(string $s): string
    {
        return '<span style="color:#6b7280;font-size:12px">'.$s.'</span>';
    }

    // ---------------------------------------------------------------- Onboarding tasks

    public static function taskColumns(bool $showEmployee = true): array
    {
        return array_values(array_filter([
            $showEmployee ? TextColumn::make('checklist.employee.name')->label('Employee')->weight('bold')->searchable()
                ->description(fn (ChecklistTask $r) => $r->checklist?->title) : null,
            TextColumn::make('title')->label('Task')->wrap()->description(fn (ChecklistTask $r) => $r->description ? strip_tags($r->description) : null),
            TextColumn::make('assignee')->label('Who')->badge()->color('gray')->formatStateUsing(fn ($state) => \App\Models\Hr\Checklist::ASSIGNEES[$state] ?? $state),
            TextColumn::make('due_date')->label('Due')->date('j M Y')->sortable()
                ->color(fn (ChecklistTask $r) => $r->isOverdue() ? 'danger' : null)->description(fn (ChecklistTask $r) => $r->isOverdue() ? 'Overdue' : null),
            TextColumn::make('done_at')->label('Done')->formatStateUsing(fn ($state, ChecklistTask $r) => $state ? $r->done_at->format('j M').($r->doneBy ? ' · '.$r->doneBy->name : '') : null)
                ->placeholder('Open')->color(fn ($state) => $state ? 'success' : 'warning'),
        ]));
    }

    public static function taskActions(): array
    {
        return [
            Action::make('done')->label('Mark done')->icon('heroicon-o-check')->color('success')->modalWidth('lg')
                ->visible(fn (ChecklistTask $record) => ! $record->done_at && $record->checklist?->status === 'open' && OnboardingService::canDo($record, Auth::user()))
                ->modalHeading(fn (ChecklistTask $record) => $record->title)
                ->modalDescription(fn (ChecklistTask $record) => $record->description)
                ->schema(fn (ChecklistTask $record) => [
                    FileUpload::make('file')->label($record->requires_upload ? 'Document (required)' : 'Document (optional)')->required($record->requires_upload && ! $record->file_path)
                        ->disk('local')->directory(OnboardingService::FILE_DIR)->visibility('private')->storeFileNamesIn('file_name')
                        ->acceptedFileTypes(self::FILE_TYPES)->maxSize(8192),
                    TextInput::make('note')->maxLength(255),
                ])
                ->action(fn (ChecklistTask $record, array $data) => Acc::orHalt(fn () => app(OnboardingService::class)->complete($record, Auth::user(), $data['note'] ?? null,
                    $data['file'] ?? null, $data['file_name'] ?? null), 'Done')),
            Action::make('undo')->label('Not done')->icon('heroicon-o-arrow-uturn-left')->color('gray')->requiresConfirmation()
                ->visible(fn (ChecklistTask $record) => (bool) $record->done_at && $record->checklist?->status !== 'cancelled' && OnboardingService::canDo($record, Auth::user()))
                ->action(fn (ChecklistTask $record) => Acc::orHalt(fn () => app(OnboardingService::class)->reopen($record, Auth::user()), 'Task re-opened')),
            Action::make('file')->label('Document')->icon('heroicon-o-paper-clip')->color('gray')
                ->visible(fn (ChecklistTask $record) => (bool) $record->file_path)
                ->url(fn (ChecklistTask $record) => self::fileUrl('task', $record->id), shouldOpenInNewTab: true),
        ];
    }

    // ---------------------------------------------------------------- Goals

    public static function goalForm(?int $employeeId = null, ?array $employeeOptions = null): array
    {
        return [Grid::make(2)->schema([
            Select::make('employee_id')->label('Employee')->required()->searchable()->visible($employeeId === null)
                ->options(fn () => $employeeOptions ?? Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('cycle_id')->label('Review cycle')->placeholder('Not in a review yet')
                ->options(fn () => ReviewCycle::query()->whereIn('status', ['draft', 'open'])->orderByDesc('period_end')->pluck('name', 'id')->all())
                ->helperText('Goals not in a cycle join the next review you launch.'),
            TextInput::make('title')->label('Goal')->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('description')->rows(2)->maxLength(2000)->columnSpanFull(),
            TextInput::make('measure')->label('How it is measured (KPI)')->maxLength(255),
            TextInput::make('target')->maxLength(255),
            TextInput::make('weight')->label('Weight in the review')->numeric()->minValue(0)->maxValue(100)->suffix('%')->default(0)
                ->helperText('All goals in a review add up to 100%.'),
            DatePicker::make('due_date')->label('Due')->native(false),
            Select::make('status')->options(Goal::STATUSES)->default('active')->required(),
        ])];
    }

    public static function goalColumns(bool $showEmployee = true): array
    {
        return array_values(array_filter([
            $showEmployee ? TextColumn::make('employee.name')->label('Employee')->weight('bold')->searchable()->sortable() : null,
            TextColumn::make('title')->label('Goal')->wrap()->weight($showEmployee ? null : 'bold')
                ->description(fn (Goal $r) => collect([$r->measure ? 'KPI: '.$r->measure : null, $r->target ? 'Target: '.$r->target : null])->filter()->implode(' · ') ?: null),
            TextColumn::make('cycle.name')->label('Review')->placeholder('—')->toggleable(),
            TextColumn::make('weight')->label('Weight')->formatStateUsing(fn ($state) => (float) $state > 0 ? rtrim(rtrim(number_format((float) $state, 2), '0'), '.').'%' : '—')->alignEnd(),
            TextColumn::make('progress')->label('Progress')->formatStateUsing(fn ($state) => (int) $state.'%')->alignEnd()
                ->description(fn (Goal $r) => $r->progress_note),
            TextColumn::make('due_date')->label('Due')->date('j M Y')->placeholder('—')->sortable(),
            TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Goal::STATUSES[$state] ?? $state)->color(fn ($state) => Goal::COLORS[$state] ?? 'gray'),
        ]));
    }

    public static function goalActions(): array
    {
        return [
            Action::make('progress')->label('Update progress')->icon('heroicon-o-arrow-trending-up')->color('gray')
                ->visible(fn (Goal $record) => $record->status === 'active' && (EssAccess::employee()?->id === $record->employee_id || PerformanceService::canManageGoals($record->employee, Auth::user())))
                ->fillForm(fn (Goal $record) => ['progress' => $record->progress, 'note' => $record->progress_note])
                ->schema([TextInput::make('progress')->label('Progress')->numeric()->minValue(0)->maxValue(100)->suffix('%')->required(),
                    TextInput::make('note')->maxLength(500)])
                ->action(fn (Goal $record, array $data) => Acc::orHalt(fn () => app(PerformanceService::class)->updateProgress($record, (int) $data['progress'], $data['note'] ?? null, Auth::user()), 'Progress saved')),
            Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->color('gray')->modalWidth('3xl')
                ->visible(fn (Goal $record) => PerformanceService::canManageGoals($record->employee, Auth::user()) && EssAccess::employee()?->id !== $record->employee_id)
                ->fillForm(fn (Goal $record) => $record->only(['cycle_id', 'title', 'description', 'measure', 'target', 'weight', 'due_date', 'status']))
                ->schema(fn (Goal $record) => self::goalForm($record->employee_id))
                ->action(fn (Goal $record, array $data) => Acc::orHalt(fn () => app(PerformanceService::class)->saveGoal($data, $record, Auth::user()), 'Goal saved')),
        ];
    }

    // ---------------------------------------------------------------- Reviews

    public static function reviewColumns(bool $showEmployee = true): array
    {
        $r = fn ($state) => $state !== null ? ReviewCycle::ratingLabel((float) $state) : '—';

        return array_values(array_filter([
            $showEmployee ? TextColumn::make('employee.name')->label('Employee')->weight('bold')->searchable()->sortable()
                ->description(fn (Review $x) => $x->reviewer ? 'Manager: '.$x->reviewer->name : 'No manager: HR reviews') : null,
            TextColumn::make('cycle.name')->label('Review')->description(fn (Review $x) => $x->cycle?->period_start->format('M Y').' – '.$x->cycle?->period_end->format('M Y')),
            TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Review::STATUSES[$state] ?? $state)->color(fn ($state) => Review::COLORS[$state] ?? 'gray')
                ->description(fn (Review $x) => $x->status === 'completed' ? ($x->acknowledged_at ? 'Acknowledged '.$x->acknowledged_at->format('j M') : 'Not yet acknowledged') : null),
            TextColumn::make('self_rating')->label('Self')->formatStateUsing($r)->toggleable(),
            TextColumn::make('manager_rating')->label('Manager')->formatStateUsing($r),
            TextColumn::make('final_rating')->label('Final')->formatStateUsing($r)->weight('bold'),
        ]));
    }

    /** @param  string  $as  self | manager | hr */
    public static function reviewActions(string $as): array
    {
        $svc = fn () => app(PerformanceService::class);
        $draft = fn (Action $action) => [$action->makeModalSubmitAction('draft', arguments: ['draft' => true])->label('Save draft')->color('gray')];

        return array_values(array_filter([
            Action::make('view')->label('View')->icon('heroicon-o-eye')->color('gray')->modalWidth('4xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalHeading(fn (Review $record) => $record->cycle->name.' · '.$record->employee->name)
                ->modalContent(fn (Review $record) => self::reviewDetail($record, $as)),
            $as === 'self' ? Action::make('selfAssess')->label('Self-assessment')->icon('heroicon-o-pencil-square')->color('primary')->modalWidth('4xl')
                ->visible(fn (Review $record) => $record->status === 'self' && $record->cycle->status !== 'closed' && EssAccess::employee()?->id === $record->employee_id)
                ->modalHeading(fn (Review $record) => $record->cycle->name.': my self-assessment')
                ->modalDescription(fn (Review $record) => $record->cycle->instructions ?: 'Score each goal from 1 (unacceptable) to 5 (outstanding). "Save draft" keeps it; "Send to my manager" submits it.')
                ->fillForm(fn (Review $record) => self::reviewFill($record, 'self'))
                ->schema(fn (Review $record) => self::reviewForm($record, 'self'))
                ->extraModalFooterActions($draft)->modalSubmitActionLabel('Send to my manager')
                ->action(fn (Review $record, array $data, array $arguments) => Acc::orHalt(fn () => $svc()->saveSelf($record, self::reviewData($record, $data), ! ($arguments['draft'] ?? false), Auth::user()),
                    ($arguments['draft'] ?? false) ? 'Draft saved' : 'Sent to your manager')) : null,
            $as === 'self' ? Action::make('acknowledge')->label('Acknowledge')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn (Review $record) => $record->status === 'completed' && ! $record->acknowledged_at && EssAccess::employee()?->id === $record->employee_id)
                ->modalDescription('Acknowledging means you have read the review; it does not mean you agree. Add your comments below if you wish.')
                ->schema([Textarea::make('comment')->label('My comments (optional)')->rows(3)->maxLength(2000)])
                ->action(fn (Review $record, array $data) => Acc::orHalt(fn () => $svc()->acknowledge($record, $data['comment'] ?? null, Auth::user()), 'Thank you')) : null,
            $as !== 'self' ? Action::make('managerReview')->label('Manager review')->icon('heroicon-o-pencil-square')->color('primary')->modalWidth('4xl')
                ->visible(fn (Review $record) => $record->status === 'manager' && $record->cycle->status !== 'closed'
                    && ($svc()->isReviewer($record, Auth::user()) || ($as === 'hr' && EssAccess::isHr())) && EssAccess::employee()?->id !== $record->employee_id)
                ->modalHeading(fn (Review $record) => 'Review '.$record->employee->name)
                ->fillForm(fn (Review $record) => self::reviewFill($record, 'manager'))
                ->schema(fn (Review $record) => self::reviewForm($record, 'manager'))
                ->extraModalFooterActions($draft)->modalSubmitActionLabel('Send to HR')
                ->action(fn (Review $record, array $data, array $arguments) => Acc::orHalt(fn () => $svc()->saveManager($record, self::reviewData($record, $data), ! ($arguments['draft'] ?? false), Auth::user()),
                    ($arguments['draft'] ?? false) ? 'Draft saved' : 'Sent to HR for calibration')) : null,
            $as === 'hr' ? Action::make('skipSelf')->label('Skip self-assessment')->icon('heroicon-o-forward')->color('gray')->requiresConfirmation()
                ->visible(fn (Review $record) => $record->status === 'self')
                ->modalDescription('Moves the review to the manager without the employee\'s self-assessment (e.g. they are away).')
                ->action(fn (Review $record) => Acc::orHalt(fn () => $svc()->skipSelf($record), 'Moved to the manager')) : null,
            $as === 'hr' ? Action::make('finalise')->label('Finalise')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn (Review $record) => $record->status === 'calibration')
                ->modalDescription(fn (Review $record) => 'Manager rating: '.ReviewCycle::ratingLabel($record->manager_rating).'. Change it only after calibration, and say why.')
                ->fillForm(fn (Review $record) => ['final_rating' => $record->manager_rating])
                ->schema([TextInput::make('final_rating')->label('Final rating (1–5)')->numeric()->minValue(1)->maxValue(5)->step(0.01)->required(),
                    TextInput::make('calibration_note')->label('Reason for a change')->maxLength(255)])
                ->action(fn (Review $record, array $data) => Acc::orHalt(fn () => $svc()->finalise($record, (float) $data['final_rating'], $data['calibration_note'] ?? null, Auth::user()), 'Review completed')) : null,
            $as === 'hr' ? Action::make('reopen')->label('Send back')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn (Review $record) => in_array($record->status, ['manager', 'calibration', 'completed'], true) && $record->cycle->status !== 'closed')
                ->schema([Select::make('to')->label('Send back to')->options(['manager' => 'The manager', 'self' => 'The employee (self-assessment)'])->default('manager')->required()])
                ->action(fn (Review $record, array $data) => Acc::orHalt(fn () => $svc()->reopen($record, $data['to'], Auth::user()), 'Sent back')) : null,
            Action::make('print')->label('Print')->icon('heroicon-o-printer')->color('gray')
                ->url(fn (Review $record) => route('hr.print.review', ['review' => $record->id]), shouldOpenInNewTab: true),
        ]));
    }

    /** Form: one score + comment per goal (or an overall score), plus comments. */
    public static function reviewForm(Review $r, string $who): array
    {
        $goals = app(PerformanceService::class)->goalsFor($r);
        $scores = $r->scores()->get()->keyBy('goal_id');
        $fields = [];
        foreach ($goals as $g) {
            $hint = collect([$g->measure ? 'KPI: '.e($g->measure) : null, $g->target ? 'Target: '.e($g->target) : null,
                (float) $g->weight > 0 ? 'Weight '.rtrim(rtrim(number_format($g->weight, 2), '0'), '.').'%' : null, 'Progress '.$g->progress.'%'])->filter()->implode(' · ');
            if ($who === 'manager' && ($s = $scores[$g->id] ?? null) && $s->self_score) {
                $hint .= '<br><b>Self-score:</b> '.e(ReviewCycle::scaleOptions()[$s->self_score]).($s->self_comment ? ' — <i>'.e($s->self_comment).'</i>' : '');
            }
            $fields[] = Section::make($g->title)->description(new HtmlString($hint))->compact()->schema([Grid::make(3)->schema([
                Select::make('s_'.$g->id)->label('Score')->options(ReviewCycle::scaleOptions()),
                TextInput::make('c_'.$g->id)->label('Comment')->maxLength(1000)->columnSpan(2),
            ])]);
        }
        if ($goals->isEmpty()) {
            $fields[] = Select::make('overall')->label('Overall rating')->options(ReviewCycle::scaleOptions())
                ->helperText('There are no goals in this review, so give one overall rating.');
        }
        $fields[] = Textarea::make('comments')->label($who === 'self' ? 'My comments on the period' : 'Overall comments')->rows(3)->maxLength(4000);
        if ($who === 'manager') {
            $fields[] = Grid::make(2)->schema([
                Textarea::make('strengths')->label('Strengths')->rows(3)->maxLength(2000),
                Textarea::make('development')->label('Development areas / training')->rows(3)->maxLength(2000),
            ]);
        }

        return $fields;
    }

    public static function reviewFill(Review $r, string $who): array
    {
        $out = ['comments' => $who === 'self' ? $r->self_comments : $r->manager_comments];
        foreach ($r->scores()->get() as $s) {
            $out['s_'.$s->goal_id] = $s->{$who.'_score'};
            $out['c_'.$s->goal_id] = $s->{$who.'_comment'};
        }
        if ($who === 'manager') {
            $out += ['strengths' => $r->strengths, 'development' => $r->development];
        }
        $rating = $who === 'self' ? $r->self_rating : $r->manager_rating;
        if ($rating !== null) {
            $out['overall'] = (int) round($rating);
        }

        return $out;
    }

    public static function reviewData(Review $r, array $data): array
    {
        $scores = [];
        foreach (app(PerformanceService::class)->goalsFor($r) as $g) {
            $scores[$g->id] = ['score' => $data['s_'.$g->id] ?? null, 'comment' => $data['c_'.$g->id] ?? null];
        }

        return ['scores' => $scores, 'overall' => $data['overall'] ?? null, 'comments' => $data['comments'] ?? null,
            'strengths' => $data['strengths'] ?? null, 'development' => $data['development'] ?? null];
    }

    /** @param  string  $as  self | manager | hr: the employee doesn't see manager drafts before the review is sent on */
    public static function reviewDetail(Review $r, string $as = 'hr'): HtmlString
    {
        $r->loadMissing(['cycle', 'employee', 'reviewer', 'finaliser']);
        $goals = app(PerformanceService::class)->goalsFor($r);
        $scores = $r->scores()->get()->keyBy('goal_id');
        $showManager = $as !== 'self' || in_array($r->status, ['completed'], true);
        $cell = 'padding:7px 8px;border-bottom:1px solid rgba(127,127,127,.15);vertical-align:top';
        $sc = fn ($v) => $v ? (int) $v.'/5' : '—';
        $rows = '';
        foreach ($goals as $g) {
            $s = $scores[$g->id] ?? null;
            $rows .= '<tr><td style="'.$cell.'"><b>'.e($g->title).'</b><br>'.self::muted(e(collect([$g->measure, (float) $g->weight > 0 ? rtrim(rtrim(number_format($g->weight, 2), '0'), '.').'%' : null, 'progress '.$g->progress.'%'])->filter()->implode(' · '))).'</td>'
                .'<td style="'.$cell.';text-align:center">'.$sc($s?->self_score).($s?->self_comment ? '<br>'.self::muted(e($s->self_comment)) : '').'</td>'
                .'<td style="'.$cell.';text-align:center">'.($showManager ? $sc($s?->manager_score).($s?->manager_comment ? '<br>'.self::muted(e($s->manager_comment)) : '') : '—').'</td></tr>';
        }
        $table = $goals->isEmpty() ? '<p style="color:#6b7280">No goals in this review: an overall rating is used.</p>'
            : '<table style="width:100%;border-collapse:collapse;font-size:13px"><tr><th style="'.$cell.';text-align:left">Goal</th><th style="'.$cell.'">Self</th><th style="'.$cell.'">Manager</th></tr>'.$rows.'</table>';
        $box = fn ($label, $value) => '<div style="border:1px solid rgba(127,127,127,.18);border-radius:12px;padding:10px 12px"><div style="font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;font-weight:700">'.$label.'</div><div style="font-size:16px;font-weight:800;margin-top:2px">'.$value.'</div></div>';
        $ratings = '<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:14px">'.$box('Self', e(ReviewCycle::ratingLabel($r->self_rating)))
            .$box('Manager', $showManager ? e(ReviewCycle::ratingLabel($r->manager_rating)) : '—').$box('Final', e(ReviewCycle::ratingLabel($r->final_rating))).'</div>';
        $text = '';
        foreach (array_filter(['Employee comments' => $r->self_comments, 'Manager comments' => $showManager ? $r->manager_comments : null, 'Strengths' => $showManager ? $r->strengths : null,
            'Development' => $showManager ? $r->development : null, 'Calibration' => $r->calibration_note, 'Employee response' => $r->employee_comment]) as $k => $v) {
            $text .= '<div style="margin-top:10px"><b>'.$k.'</b><div style="white-space:pre-line">'.e($v).'</div></div>';
        }
        $status = '<div style="margin-bottom:10px;color:#6b7280;font-size:13px">'.e(Review::STATUSES[$r->status] ?? $r->status)
            .($r->reviewer ? ' · Manager: '.e($r->reviewer->name) : '').($r->finalised_at ? ' · Finalised '.$r->finalised_at->format('j M Y').($r->finaliser ? ' by '.e($r->finaliser->name) : '') : '')
            .($r->acknowledged_at ? ' · Acknowledged '.$r->acknowledged_at->format('j M Y') : '').'</div>';

        return new HtmlString($status.$ratings.$table.$text);
    }

    // ---------------------------------------------------------------- Training

    public static function trainingColumns(bool $showEmployee = true): array
    {
        return array_values(array_filter([
            $showEmployee ? TextColumn::make('employee.name')->label('Employee')->weight('bold')->searchable()->sortable() : null,
            TextColumn::make('course.name')->label('Course')->wrap()->weight($showEmployee ? null : 'bold')->searchable()
                ->description(fn (TrainingRecord $r) => Course::CATEGORIES[$r->course?->category] ?? null),
            TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => TrainingRecord::STATUSES[$state] ?? $state)->color(fn ($state) => TrainingRecord::COLORS[$state] ?? 'gray')
                ->description(fn (TrainingRecord $r) => $r->self_reported && ! $r->verified_at ? 'Waiting for HR to verify' : null),
            TextColumn::make('start_date')->label('Date')->formatStateUsing(fn ($state, TrainingRecord $r) => ($r->completed_on ?? $r->start_date)?->format('j M Y'))->placeholder('—')->sortable(),
            TextColumn::make('expires_on')->label('Expires')->date('j M Y')->placeholder('—')->sortable()
                ->color(fn (TrainingRecord $r) => $r->expires_on && $r->expires_on->lt(now()->startOfDay()) ? 'danger' : ($r->expires_on && $r->expires_on->lte(now()->addDays(TrainingService::EXPIRING_DAYS)) ? 'warning' : null)),
            $showEmployee ? TextColumn::make('cost')->label('Cost')->formatStateUsing(fn ($state) => $state !== null ? Acc::money($state) : '—')->alignEnd()->toggleable() : null,
        ]));
    }

    public static function certificateAction(): Action
    {
        return Action::make('certificate')->label('Certificate')->icon('heroicon-o-paper-clip')->color('gray')
            ->visible(fn (TrainingRecord $record) => (bool) $record->certificate_path)
            ->url(fn (TrainingRecord $record) => self::fileUrl('training', $record->id), shouldOpenInNewTab: true);
    }

    public static function certificateUpload(bool $required = false): FileUpload
    {
        return FileUpload::make('certificate_path')->label('Certificate')->required($required)->disk('local')->directory(TrainingService::FILE_DIR)->visibility('private')
            ->storeFileNamesIn('certificate_name')->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/heic'])->maxSize(8192);
    }

    // ---------------------------------------------------------------- Interviews

    public static function interviewFeedbackSchema(): array
    {
        return [Grid::make(2)->schema([
            Select::make('status')->label('Result')->options(['done' => 'Interview held', 'no_show' => 'Did not attend', 'cancelled' => 'Cancelled'])->default('done')->required()->live(),
            Select::make('score')->label('Score')->options(ReviewCycle::scaleOptions())->visible(fn (Get $get) => $get('status') === 'done')->required(fn (Get $get) => $get('status') === 'done'),
            Select::make('recommendation')->options(Interview::RECOMMENDATIONS)->visible(fn (Get $get) => $get('status') === 'done')->required(fn (Get $get) => $get('status') === 'done'),
            Textarea::make('feedback')->label('Feedback')->rows(4)->maxLength(4000)->columnSpanFull(),
        ])];
    }

    public static function interviewFeedbackAction(): Action
    {
        return Action::make('feedback')->label('Record result')->icon('heroicon-o-chat-bubble-left-ellipsis')->color('primary')->modalWidth('2xl')
            ->visible(fn (Interview $record) => app(RecruitmentService::class)->canGiveFeedback($record, Auth::user()))
            ->modalHeading(fn (Interview $record) => 'Interview: '.$record->application->name.' · '.$record->application->vacancy->title)
            ->fillForm(fn (Interview $record) => ['status' => $record->status === 'scheduled' ? 'done' : $record->status, 'score' => $record->score,
                'recommendation' => $record->recommendation, 'feedback' => $record->feedback])
            ->schema(self::interviewFeedbackSchema())
            ->action(fn (Interview $record, array $data) => Acc::orHalt(fn () => app(RecruitmentService::class)->recordFeedback($record, $data, Auth::user()), 'Interview result saved'));
    }

    // ---------------------------------------------------------------- Discipline & grievances

    public static function caseDetail(DisciplinaryCase $c, bool $forEmployee = false): HtmlString
    {
        $c->loadMissing('employee');
        $row = fn ($k, $v) => $v ? '<tr><td style="padding:5px 8px;color:#6b7280;width:30%;vertical-align:top">'.$k.'</td><td style="padding:5px 8px;white-space:pre-line">'.$v.'</td></tr>' : '';
        $html = '<table style="width:100%;font-size:13px;border-collapse:collapse">'
            .$row('Case', e($c->reference).' · '.e(DisciplinaryCase::STATUSES[$c->status] ?? $c->status))
            .$row('Category', e(DisciplinaryCase::CATEGORIES[$c->category] ?? $c->category))
            .$row('Matter', e($c->offence))
            .$row('Incident date', $c->incident_date?->format('j M Y'))
            .($forEmployee ? '' : $row('Description', e((string) $c->description)).$row('Reported by', e((string) $c->reported_by)).$row('Investigator', e((string) $c->investigator)).$row('Investigation', e((string) $c->investigation_notes)))
            .$row('Precautionary suspension', $c->suspended ? 'Yes, on full pay, from '.$c->suspended_from?->format('j M Y') : null)
            .$row('Charges', e((string) $c->charges))
            .$row('Hearing', $c->hearing_at ? $c->hearing_at->format('D j M Y H:i').($c->hearing_location ? ' · '.e($c->hearing_location) : '').($c->chairperson ? ' · Chair: '.e($c->chairperson) : '') : null)
            .$row('Outcome', $c->outcome ? '<b>'.e(DisciplinaryCase::OUTCOMES[$c->outcome]).'</b> on '.$c->outcome_date?->format('j M Y').($c->warning_expires_on ? ' · valid until '.$c->warning_expires_on->format('j M Y') : '') : null)
            .$row('Outcome notes', e((string) $c->outcome_notes))
            .$row('Appeal', $c->appeal_lodged_on ? 'Lodged '.$c->appeal_lodged_on->format('j M Y').($c->appeal_outcome ? ' · '.e(DisciplinaryCase::APPEAL_OUTCOMES[$c->appeal_outcome]) : ' · pending').($c->appeal_notes ? "\n".e($c->appeal_notes) : '') : null)
            .$row('Acknowledged', $c->acknowledged_at ? $c->acknowledged_at->format('j M Y H:i').($c->employee_comment ? "\n“".e($c->employee_comment).'”' : '') : ($c->outcome ? 'Not yet' : null))
            .'</table>';
        if (! $forEmployee && $c->employee) {
            $w = app(DisciplineService::class)->activeWarnings($c->employee, $c->id);
            if ($w->isNotEmpty()) {
                $html .= '<div style="margin-top:10px;padding:10px 12px;border-radius:10px;background:rgba(242,194,0,.12)"><b>Other valid warnings:</b> '
                    .$w->map(fn ($x) => e(DisciplinaryCase::OUTCOMES[$x->outcome]).' ('.e($x->offence).', until '.$x->warning_expires_on->format('j M Y').')')->implode('; ').'</div>';
            }
        }

        return new HtmlString($html);
    }

    public static function grievanceForm(bool $hr = false): array
    {
        return [Grid::make(2)->schema([
            Select::make('employee_id')->label('Employee')->visible($hr)->required($hr)->searchable()
                ->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('category')->options(Grievance::CATEGORIES)->required()->default('other'),
            TextInput::make('subject')->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('description')->label('What happened')->required()->rows(5)->maxLength(5000)->columnSpanFull(),
            Select::make('against_employee_id')->label('About a person (optional)')->searchable()
                ->options(fn () => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            TextInput::make('desired_outcome')->label('What would resolve it?')->maxLength(500),
        ])];
    }

    public static function grievanceColumns(bool $showEmployee = true): array
    {
        return array_values(array_filter([
            TextColumn::make('reference')->label('Ref.')->searchable(),
            $showEmployee ? TextColumn::make('employee.name')->label('Employee')->weight('bold')->searchable() : null,
            TextColumn::make('subject')->wrap()->description(fn (Grievance $g) => Grievance::CATEGORIES[$g->category] ?? null),
            $showEmployee ? TextColumn::make('against.name')->label('About')->placeholder('—') : null,
            TextColumn::make('created_at')->label('Lodged')->date('j M Y')->sortable(),
            TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Grievance::STATUSES[$state] ?? $state)->color(fn ($state) => Grievance::COLORS[$state] ?? 'gray')
                ->description(fn (Grievance $g) => $g->status === 'resolved' ? \Illuminate\Support\Str::limit((string) $g->resolution, 80) : null),
        ]));
    }

    public static function grievanceDetail(Grievance $g): HtmlString
    {
        $row = fn ($k, $v) => $v ? '<tr><td style="padding:5px 8px;color:#6b7280;width:30%;vertical-align:top">'.$k.'</td><td style="padding:5px 8px;white-space:pre-line">'.$v.'</td></tr>' : '';

        return new HtmlString('<table style="width:100%;font-size:13px;border-collapse:collapse">'
            .$row('Reference', e($g->reference).' · '.e(Grievance::STATUSES[$g->status] ?? $g->status))
            .$row('Category', e(Grievance::CATEGORIES[$g->category] ?? $g->category))
            .$row('Lodged', $g->created_at->format('j M Y H:i'))
            .$row('Subject', '<b>'.e($g->subject).'</b>')
            .$row('What happened', e($g->description))
            .$row('About', e((string) $g->against?->name))
            .$row('Wants', e((string) $g->desired_outcome))
            .$row('Resolution', e((string) $g->resolution))
            .$row('Handled by', e((string) $g->handler?->name))
            .'</table>');
    }
}
