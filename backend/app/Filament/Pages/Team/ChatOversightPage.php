<?php

namespace App\Filament\Pages\Team;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\AuditLog;
use App\Models\Team\Conversation;
use App\Models\Team\Flag;
use App\Models\Team\Message;
use App\Services\Team\TeamChat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Staff → Officers → Chat oversight (Chairperson / ED): reported messages, and reviewing a team chat under company
 * policy. No message is shown until a reason is given; every review goes to the read-only audit log.
 */
class ChatOversightPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-eye';

    protected static string|UnitEnum|null $navigationGroup = TeamChat::GROUP;

    protected static ?string $navigationLabel = 'Chat oversight';

    protected static ?string $title = 'Chat oversight';

    protected static ?string $slug = 'team/chat-oversight';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.team.oversight';

    /** The chat being reviewed (only shown inside the review window). */
    public ?int $reviewing = null;

    public ?int $focus = null;

    public static function canAccess(): bool
    {
        return TeamChat::canOversee();
    }

    public static function getNavigationBadge(): ?string
    {
        if (! TeamChat::canOversee()) {
            return null;
        }
        $n = Flag::query()->where('status', 'open')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getSubheading(): ?string
    {
        return 'Messages stay hidden until you give a reason. Every review is written to the audit log, and officers are told on every chat that reviews can happen.';
    }

    public function close(): void
    {
        $this->reviewing = null;
        $this->focus = null;
    }

    public function reviewAction(): Action
    {
        return Action::make('review')->label('Review')->icon('heroicon-o-eye')->color('gray')
            ->modalHeading(fn (array $arguments) => 'Review '.(Conversation::query()->with(['users', 'department'])->find($arguments['chat'] ?? 0)?->label() ?? 'chat'))
            ->modalDescription('Company policy allows management to review official work channels. Give the reason: it is kept in the audit log with your name and the time.')
            ->modalSubmitActionLabel('Open the chat')
            ->schema([Textarea::make('reason')->label('Reason for this review')->required()->minLength(10)->maxLength(500)->rows(3)
                ->placeholder('e.g. Complaint from a provider about what was promised at the visit on 3 Dec')])
            ->action(function (array $data, array $arguments) {
                $c = Conversation::query()->findOrFail((int) ($arguments['chat'] ?? 0));
                Acc::orHalt(fn () => app(TeamChat::class)->review($c, Auth::user(), $data['reason']));
                $this->reviewing = $c->id;
                $this->focus = null;
            });
    }

    /** Opening a report is itself a review, logged with the report as the reason. */
    public function openFlag(int $id): void
    {
        $f = Flag::query()->with('message.conversation')->find($id);
        abort_unless($f && $f->message && static::canAccess(), 404);
        app(TeamChat::class)->review($f->message->conversation, Auth::user(), 'Reported message #'.$f->message_id.': '.Flag::REASONS[$f->reason]);
        $this->reviewing = $f->message->conversation_id;
        $this->focus = $f->message_id;
    }

    public function closeReportAction(): Action
    {
        return Action::make('closeReport')->label('Close the report')->color('success')
            ->schema([
                Radio::make('status')->label('Outcome')->options(['actioned' => Flag::STATUSES['actioned'], 'dismissed' => Flag::STATUSES['dismissed']])->required(),
                Textarea::make('outcome_note')->label('What was done (kept on record)')->required()->minLength(5)->rows(3),
            ])
            ->action(function (array $data, array $arguments) {
                $f = Flag::query()->findOrFail((int) ($arguments['flag'] ?? 0));
                Acc::orHalt(fn () => app(TeamChat::class)->resolveFlag($f, Auth::user(), $data['status'], $data['outcome_note']), 'Report closed');
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('retention')->label('Retention')->icon('heroicon-o-archive-box')->color('gray')->modalWidth('md')
                ->fillForm(fn () => ['days' => TeamChat::retentionDays()])
                ->schema([TextInput::make('days')->label('Delete chat messages after (days)')->numeric()->integer()->minValue(365)->maxValue(3650)->required()
                    ->helperText('Between 1 and 10 years. Messages under an open report are kept until it is closed. Audit records are never deleted.')])
                ->action(fn (array $data) => Acc::orHalt(fn () => app(TeamChat::class)->saveRetention((int) $data['days'], Auth::user()), 'Saved')),
        ];
    }

    protected function getViewData(): array
    {
        $me = Auth::user();
        $chat = null;
        $messages = collect();
        if ($this->reviewing) {
            $chat = Conversation::query()->with(['users', 'department'])->find($this->reviewing);
            if (! $chat || ! TeamChat::reviewedRecently($chat, $me)) {
                $chat = null;
                $this->reviewing = null;
            } else {
                $messages = Message::query()->where('conversation_id', $chat->id)->with(['user:id,name', 'flags'])->orderByDesc('id')->limit(300)->get()->reverse()->values();
            }
        }

        return [
            'chat' => $chat,
            'messages' => $messages,
            'flags' => Flag::query()->with(['message.conversation.users', 'message.conversation.department', 'message.user', 'user', 'reviewer'])
                ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(50)->get(),
            'chats' => Conversation::query()->with(['users:id,name', 'department:id,name'])->withCount('messages')->whereHas('messages')
                ->orderByDesc('last_message_at')->limit(200)->get(),
            'log' => AuditLog::query()->with('user:id,name')->where('auditable_type', TeamChat::AUDIT_TYPE)->latest('id')->limit(15)->get(),
            'retention' => TeamChat::retentionDays(),
        ];
    }
}
