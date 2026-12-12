<?php

namespace App\Filament\Pages\Team;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Crm\Department;
use App\Models\Team\Announcement;
use App\Models\Team\AnnouncementRead;
use App\Services\Team\AnnouncementService;
use App\Services\Team\TeamChat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Staff → Officers → Announcements: official notices from the Chairperson and Executive Director. */
class AnnouncementsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|UnitEnum|null $navigationGroup = TeamChat::GROUP;

    protected static ?string $navigationLabel = 'Announcements';

    protected static ?string $title = 'Announcements';

    protected static ?string $slug = 'team/announcements';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.team.announcements';

    public static function canAccess(): bool
    {
        return TeamChat::can();
    }

    public static function getNavigationBadge(): ?string
    {
        $n = AnnouncementService::unreadCount(Auth::user());

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getSubheading(): ?string
    {
        return 'Official notices, operational directives and policy updates from management.';
    }

    public function acknowledge(int $id): void
    {
        $a = Announcement::query()->find($id);
        if ($a) {
            Acc::orHalt(fn () => app(AnnouncementService::class)->acknowledge($a, Auth::user()), 'Thank you, noted');
        }
    }

    public function withdrawAction(): Action
    {
        return Action::make('withdraw')->label('Withdraw')->color('danger')->requiresConfirmation()
            ->modalDescription('It disappears for everyone. The record (and who acknowledged it) is kept.')
            ->visible(fn () => AnnouncementService::canPublish(Auth::user()))
            ->action(function (array $arguments) {
                $a = Announcement::query()->findOrFail((int) ($arguments['announcement'] ?? 0));
                Acc::orHalt(fn () => app(AnnouncementService::class)->withdraw($a, Auth::user()), 'Withdrawn');
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('publish')->label('New announcement')->icon('heroicon-o-megaphone')->modalWidth('3xl')
                ->visible(fn () => AnnouncementService::canPublish(Auth::user()))
                ->modalSubmitActionLabel('Publish and notify')
                ->schema([
                    TextInput::make('title')->required()->maxLength(150),
                    MarkdownEditor::make('body')->label('Message')->required()->maxLength(10000)
                        ->toolbarButtons(['bold', 'italic', 'bulletList', 'orderedList', 'link', 'undo', 'redo']),
                    Select::make('department_id')->label('For')->placeholder('Everyone')->options(fn () => Department::options()),
                    Select::make('priority')->options(Announcement::PRIORITIES)->default('normal')->required(),
                    Toggle::make('requires_ack')->label('Ask everyone to confirm they have read it')->default(false),
                    DateTimePicker::make('expires_at')->label('Take it down on (optional)')->native(false)->seconds(false)->minDate(now()),
                ])
                ->action(fn (array $data) => Acc::orHalt(fn () => app(AnnouncementService::class)->publish($data, Auth::user()), 'Published')),
        ];
    }

    protected function getViewData(): array
    {
        $me = Auth::user();
        $items = AnnouncementService::visibleTo($me)->with(['author:id,name', 'department:id,name'])->orderByDesc('published_at')->limit(100)->get();
        $reads = AnnouncementRead::query()->where('user_id', $me->id)->whereIn('announcement_id', $items->pluck('id'))->get()->keyBy('announcement_id');
        $publisher = AnnouncementService::canPublish($me);
        $view = [
            'items' => $items,
            'reads' => $reads,
            'publisher' => $publisher,
            'stats' => $publisher ? $items->mapWithKeys(fn ($a) => [$a->id => AnnouncementService::stats($a)])->all() : [],
            'me' => $me,
        ];
        app(AnnouncementService::class)->markAllRead($me);

        return $view;
    }
}
