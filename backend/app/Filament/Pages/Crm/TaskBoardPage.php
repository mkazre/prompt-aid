<?php

namespace App\Filament\Pages\Crm;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Tasks\TaskResource;
use App\Filament\Support\CrmWorkUi;
use App\Models\Crm\Task;
use App\Services\Crm\Crm;
use App\Services\Crm\TaskService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/** Staff → CRM → Task board: tasks in columns by status; drag a card to move it. */
class TaskBoardPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|UnitEnum|null $navigationGroup = Crm::GROUP;

    protected static ?string $navigationLabel = 'Task board';

    protected static ?string $title = 'Task board';

    protected static ?string $slug = 'crm/task-board';

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.pages.crm.task-board';

    #[Url]
    public string $assignee = 'me';

    #[Url]
    public string $project = '';

    public static function canAccess(): bool
    {
        return Crm::can('view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    protected function getHeaderActions(): array
    {
        return [
            CrmWorkUi::runningTimerAction(),
            Action::make('list')->label('List')->icon('heroicon-o-list-bullet')->color('gray')->url(fn () => TaskResource::getUrl('index')),
            Action::make('new')->label('New task')->icon('heroicon-o-plus')->modalWidth('3xl')
                ->fillForm(fn () => ctype_digit($this->project) ? ['project_id' => (int) $this->project] : [])
                ->schema(CrmWorkUi::taskSchema())
                ->action(fn (array $data) => Acc::orHalt(fn () => app(TaskService::class)->save(new Task, $data, Auth::user()), 'Task added')),
        ];
    }

    /** Called from the board when a card is dropped. */
    public function move(int $taskId, string $status, ?int $beforeId = null): void
    {
        abort_unless(static::canAccess(), 403);
        try {
            app(TaskService::class)->move(Task::query()->findOrFail($taskId), $status, $beforeId, Auth::user());
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
        }
    }

    protected function getViewData(): array
    {
        $tasks = Task::query()->with(['project.customer', 'customer', 'assignee'])
            ->when($this->assignee === 'me', fn ($q) => $q->where('assignee_id', Auth::id()))
            ->when(ctype_digit($this->assignee), fn ($q) => $q->where('assignee_id', (int) $this->assignee))
            ->when(ctype_digit($this->project), fn ($q) => $q->where('project_id', (int) $this->project))
            ->where(fn ($q) => $q->where('status', '!=', 'done')->orWhere('completed_at', '>=', now()->subDays(14)))
            ->orderBy('position')->orderBy('id')->limit(800)->get();
        $me = Auth::user();

        return [
            'columns' => collect(Task::STATUSES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'color' => Task::STATUS_COLORS[$key],
                'tasks' => $tasks->where('status', $key)->values()])->values()->all(),
            'movable' => $tasks->filter(fn (Task $t) => TaskService::canWork($t, $me))->pluck('id')->flip(),
            'staff' => Crm::teamOptions(),
            'projects' => CrmWorkUi::projectOptions(),
        ];
    }
}
