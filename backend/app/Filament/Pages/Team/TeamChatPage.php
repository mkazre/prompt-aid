<?php

namespace App\Filament\Pages\Team;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Team\Conversation;
use App\Models\Team\Flag;
use App\Models\Team\Message;
use App\Models\User;
use App\Services\Team\AnnouncementService;
use App\Services\Team\TeamChat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/** Staff → Officers → Team chat: direct chats and department group chats. */
class TeamChatPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|UnitEnum|null $navigationGroup = TeamChat::GROUP;

    protected static ?string $navigationLabel = 'Team chat';

    protected static ?string $title = 'Team chat';

    protected static ?string $slug = 'team/chat';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.team.chat';

    #[Url(as: 'c')]
    public ?int $active = null;

    public string $body = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $attachment = null;

    public static function canAccess(): bool
    {
        return TeamChat::can();
    }

    public static function getNavigationBadge(): ?string
    {
        $n = TeamChat::unreadTotal(Auth::user());

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->active && ! $this->mine($this->active)) {
            $this->active = null;
        }
    }

    public function getSubheading(): ?string
    {
        return 'Direct messages and your department\'s group chat. Messages are encrypted when stored.';
    }

    private function mine(int $id): ?Conversation
    {
        $c = Conversation::query()->find($id);

        return $c && TeamChat::isMember($c, Auth::user()) ? $c : null;
    }

    public function open(int $id): void
    {
        if ($this->mine($id)) {
            $this->active = $id;
            $this->body = '';
            $this->attachment = null;
            $this->resetValidation();
        }
    }

    public function send(): void
    {
        $c = $this->active ? $this->mine($this->active) : null;
        if (! $c) {
            return;
        }
        $this->validate(['attachment' => ['nullable', 'file', 'max:10240']]);
        try {
            app(TeamChat::class)->send($c, Auth::user(), $this->body, $this->attachment);
        } catch (ValidationException $e) {
            $this->addError('body', collect($e->errors())->flatten()->first());

            return;
        }
        $this->body = '';
        $this->attachment = null;
        $this->resetValidation();
        $this->dispatch('team-chat-sent');
    }

    public function removeMessage(int $id): void
    {
        $m = Message::query()->find($id);
        if (! $m || ! $this->mine($m->conversation_id)) {
            return;
        }
        Acc::orHalt(fn () => app(TeamChat::class)->remove($m, Auth::user()), 'Message removed');
    }

    /** Polling: keeps the open chat marked as read. */
    public function refresh(): void {}

    public function newChatAction(): Action
    {
        return Action::make('newChat')->label('New message')->icon('heroicon-o-pencil-square')
            ->schema([Select::make('user_id')->label('To')->required()->searchable()->options(fn () => TeamChat::people(Auth::user()))])
            ->action(function (array $data) {
                $c = Acc::orHalt(fn () => app(TeamChat::class)->direct(Auth::user(), User::query()->findOrFail($data['user_id'])));
                $this->open($c->id);
            });
    }

    public function flagAction(): Action
    {
        return Action::make('flag')->label('Report')->modalHeading('Report this message')
            ->modalDescription('Reports go to the Chairperson and Executive Director, who will look at the message. The sender is not told who reported it.')
            ->modalSubmitActionLabel('Send report')->color('danger')
            ->schema([
                Select::make('reason')->label('Why?')->options(Flag::REASONS)->required(),
                Textarea::make('note')->label('Anything to add (optional)')->rows(2)->maxLength(2000),
            ])
            ->action(function (array $data, array $arguments) {
                $m = Message::query()->find((int) ($arguments['message'] ?? 0));
                abort_unless($m && $this->mine($m->conversation_id), 404);
                Acc::orHalt(fn () => app(TeamChat::class)->flag($m, Auth::user(), $data['reason'], $data['note'] ?? null), 'Report sent');
            });
    }

    protected function getHeaderActions(): array
    {
        return [$this->newChatAction()];
    }

    protected function getViewData(): array
    {
        $me = Auth::user();
        $chat = app(TeamChat::class);
        $list = $chat->conversationsFor($me);
        $active = $this->active ? $list->firstWhere('id', $this->active) : null;
        $messages = collect();
        if ($active) {
            $chat->markRead($active, $me);
            $active->unread = 0;
            $messages = Message::query()->where('conversation_id', $active->id)->with('user:id,name')->orderByDesc('id')->limit(200)->get()->reverse()->values();
        }

        return [
            'me' => $me,
            'list' => $list,
            'chat' => $active,
            'messages' => $messages,
            'policy' => TeamChat::POLICY,
            'announcements' => AnnouncementService::unreadCount($me),
        ];
    }
}
