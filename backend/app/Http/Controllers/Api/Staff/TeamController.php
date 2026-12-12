<?php

namespace App\Http\Controllers\Api\Staff;

use App\Models\Team\Announcement;
use App\Models\Team\AnnouncementRead;
use App\Models\Team\Conversation;
use App\Models\Team\DailyReport;
use App\Models\Team\Flag;
use App\Models\Team\Message;
use App\Models\User;
use App\Services\Team\AnnouncementService;
use App\Services\Team\DailyReportService;
use App\Services\Team\TeamChat;
use App\Support\AppWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/** Team chat, announcements and the daily report in the app (as Staff → Officers). */
class TeamController extends StaffApiController
{
    private function chatUser(Request $request): User
    {
        $u = $this->me($request);
        abort_unless(TeamChat::ready() && TeamChat::can($u), 403, 'Team chat is for officers and management.');

        return $u;
    }

    private function conversation(Request $request, int $id): Conversation
    {
        $u = $this->chatUser($request);
        $c = Conversation::query()->with(['users:id,name', 'department:id,name'])->find($id);
        abort_unless($c && TeamChat::isMember($c, $u), 404);

        return $c;
    }

    private static function message(Message $m, User $me): array
    {
        $removed = $m->isRemoved();

        return [
            'id' => $m->id, 'mine' => $m->user_id === $me->id, 'user' => $m->user ? ['id' => $m->user->id, 'name' => $m->user->name] : null,
            'body' => $removed ? null : $m->body, 'removed' => $removed,
            'file' => ! $removed && $m->file_path ? ['name' => $m->original_name ?: 'file', 'id' => $m->id] : null,
            'at' => self::iso($m->created_at),
            'can_remove' => ! $removed && $m->user_id === $me->id && $m->created_at->gte(now()->subDay()),
        ];
    }

    /** GET /api/staff/badges — counts for the tab bar. */
    public function badges(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless($u && AppWorkspace::isStaff($u), 403);
        $ready = TeamChat::ready();
        $report = 0;
        if ($ready && AppWorkspace::sales($u) && DailyReportService::canWrite($u) && now()->gt(DailyReportService::deadline(now())->subHours(2))) {
            $r = DailyReport::query()->where('user_id', $u->id)->whereDate('report_date', now()->toDateString())->value('status');
            $report = in_array($r, ['submitted', 'reviewed'], true) ? 0 : 1;
        }

        return response()->json([
            'chat' => $ready && TeamChat::can($u) ? TeamChat::unreadTotal($u) : 0,
            'announcements' => $ready ? AnnouncementService::unreadCount($u) : 0,
            'pending_ack' => $ready ? AnnouncementService::pendingAck($u) : 0,
            'report_due' => $report,
        ]);
    }

    /** GET /api/staff/chats */
    public function chats(Request $request, TeamChat $chat): JsonResponse
    {
        $u = $this->chatUser($request);
        $list = $chat->conversationsFor($u);
        $last = Message::query()->whereIn('id', Message::query()->selectRaw('MAX(id)')->whereIn('conversation_id', $list->pluck('id'))->groupBy('conversation_id'))
            ->with('user:id,name')->get()->keyBy('conversation_id');

        return response()->json([
            'policy' => TeamChat::POLICY,
            'data' => $list->map(function (Conversation $c) use ($u, $last) {
                $m = $last[$c->id] ?? null;

                return ['id' => $c->id, 'type' => $c->type, 'title' => $c->titleFor($u), 'unread' => (int) $c->unread,
                    'last_at' => self::iso($c->last_message_at),
                    'preview' => $m ? (($m->user_id === $u->id ? 'You: ' : ($c->type === 'department' ? ($m->user?->name ?? '').': ' : ''))
                        .($m->isRemoved() ? 'Message removed' : ($m->body ? mb_strimwidth($m->body, 0, 80, '…') : 'Sent a file'))) : null];
            })->values(),
        ]);
    }

    /** GET /api/staff/chats/people — who I can start a direct chat with. */
    public function people(Request $request): JsonResponse
    {
        $u = $this->chatUser($request);

        return response()->json(['data' => collect(TeamChat::people($u))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values()]);
    }

    /** POST /api/staff/chats/direct {user_id} */
    public function direct(Request $request, TeamChat $chat): JsonResponse
    {
        $u = $this->chatUser($request);
        $request->validate(['user_id' => ['required', 'integer']]);
        $other = User::query()->findOrFail($request->integer('user_id'));
        $c = $chat->direct($u, $other);

        return response()->json(['id' => $c->id, 'title' => $c->load('users')->titleFor($u)]);
    }

    /** GET /api/staff/chats/{id}/messages?before= — newest 50 (older pages with before=id); marks the chat read. */
    public function messages(Request $request, int $id, TeamChat $chat): JsonResponse
    {
        $c = $this->conversation($request, $id);
        $u = $request->user();
        $before = $request->integer('before');
        $rows = Message::query()->where('conversation_id', $c->id)->with('user:id,name')->when($before, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')->limit(50)->get();
        if (! $before) {
            $chat->markRead($c, $u);
        }

        return response()->json([
            'chat' => ['id' => $c->id, 'type' => $c->type, 'title' => $c->titleFor($u), 'members' => $c->users->pluck('name')->values()],
            'policy' => TeamChat::POLICY,
            'flag_reasons' => Flag::REASONS,
            'data' => $rows->reverse()->map(fn (Message $m) => self::message($m, $u))->values(),
            'has_more' => $rows->count() === 50,
        ]);
    }

    /** POST /api/staff/chats/{id}/messages (multipart: body, file) */
    public function send(Request $request, int $id, TeamChat $chat): JsonResponse
    {
        $c = $this->conversation($request, $id);
        $request->validate(['body' => ['nullable', 'string', 'max:4000'], 'file' => ['nullable', 'file', 'max:10240']]);
        $m = $chat->send($c, $request->user(), $request->input('body'), $request->file('file'));

        return response()->json(['message' => self::message($m->load('user:id,name'), $request->user())], 201);
    }

    /** DELETE /api/staff/messages/{id} */
    public function remove(Request $request, int $id, TeamChat $chat): JsonResponse
    {
        $this->chatUser($request);
        $m = Message::query()->with('conversation')->findOrFail($id);
        abort_unless(TeamChat::isMember($m->conversation, $request->user()), 404);
        $chat->remove($m, $request->user());

        return response()->json(['message' => 'Message removed']);
    }

    /** POST /api/staff/messages/{id}/flag {reason, note} */
    public function flag(Request $request, int $id, TeamChat $chat): JsonResponse
    {
        $this->chatUser($request);
        $m = Message::query()->with('conversation')->findOrFail($id);
        abort_unless(TeamChat::isMember($m->conversation, $request->user()), 404);
        $request->validate(['reason' => ['required', 'string'], 'note' => ['nullable', 'string', 'max:2000']]);
        $chat->flag($m, $request->user(), (string) $request->input('reason'), $request->input('note'));

        return response()->json(['message' => 'Reported. Management will look at it.']);
    }

    /** GET /api/staff/messages/{id}/file-link — a 10-minute signed link to the decrypted file. */
    public function fileLink(Request $request, int $id): JsonResponse
    {
        $this->chatUser($request);
        $m = Message::query()->with('conversation')->findOrFail($id);
        abort_unless($m->file_path && ! $m->isRemoved() && $m->conversation && TeamChat::canRead($m->conversation, $request->user()), 404);

        return response()->json(['url' => URL::temporarySignedRoute('app-doc.team-file', now()->addMinutes(10), ['message' => $m->id, 'u' => $request->user()->id]),
            'name' => $m->original_name ?: 'file']);
    }

    /** GET /api/staff/announcements — then marks them read. */
    public function announcements(Request $request, AnnouncementService $svc): JsonResponse
    {
        $u = $request->user();
        abort_unless($u && AppWorkspace::isStaff($u) && TeamChat::ready(), 403);
        $items = AnnouncementService::visibleTo($u)->with(['author:id,name', 'department:id,name'])->orderByDesc('published_at')->limit(100)->get();
        $reads = AnnouncementRead::query()->where('user_id', $u->id)->whereIn('announcement_id', $items->pluck('id'))->get()->keyBy('announcement_id');
        $out = $items->map(fn (Announcement $a) => [
            'id' => $a->id, 'title' => $a->title, 'body' => $a->body, 'priority' => $a->priority, 'priority_label' => Announcement::PRIORITIES[$a->priority] ?? $a->priority,
            'audience' => $a->department?->name ?? 'Everyone', 'by' => $a->author?->name, 'at' => self::iso($a->published_at), 'expires_at' => self::iso($a->expires_at),
            'requires_ack' => (bool) $a->requires_ack && $a->published_by !== $u->id,
            'new' => ! isset($reads[$a->id]), 'acknowledged_at' => self::iso($reads[$a->id]->acknowledged_at ?? null),
        ])->values();
        $svc->markAllRead($u);

        return response()->json(['data' => $out]);
    }

    /** POST /api/staff/announcements/{id}/acknowledge */
    public function acknowledge(Request $request, int $id, AnnouncementService $svc): JsonResponse
    {
        $u = $request->user();
        abort_unless($u && AppWorkspace::isStaff($u) && TeamChat::ready(), 403);
        $svc->acknowledge(Announcement::query()->findOrFail($id), $u);

        return response()->json(['message' => 'Thank you. Your confirmation is recorded.']);
    }

    private function reportDay(Request $request): Carbon
    {
        $d = (string) $request->input('date', $request->query('date', ''));
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? Carbon::parse($d) : now();

        return $day->startOfDay();
    }

    private static function report(?DailyReport $r): ?array
    {
        return $r ? [
            'id' => $r->id, 'date' => $r->report_date->toDateString(), 'status' => $r->status, 'status_label' => DailyReport::STATUSES[$r->status] ?? $r->status,
            'achievements' => $r->achievements, 'challenges' => $r->challenges, 'plan_tomorrow' => $r->plan_tomorrow, 'support_needed' => $r->support_needed,
            'submitted_at' => self::iso($r->submitted_at), 'is_late' => (bool) $r->is_late, 'reviewer' => $r->reviewer?->name,
            'reviewed_at' => self::iso($r->reviewed_at), 'review_note' => $r->review_note,
        ] : null;
    }

    /** GET /api/staff/daily-report?date= */
    public function dailyReport(Request $request, DailyReportService $svc): JsonResponse
    {
        $u = $this->me($request);
        abort_unless(TeamChat::ready() && DailyReportService::canWrite($u), 403, 'Daily reports are for field officers and the sales team.');
        $day = $this->reportDay($request);
        $r = $svc->forDay($u, $day);
        $locked = $r && in_array($r->status, ['submitted', 'reviewed'], true);

        return response()->json([
            'date' => $day->toDateString(),
            'report' => self::report($r?->load('reviewer:id,name')),
            'locked' => $locked,
            'metrics' => DailyReportService::describe($locked && $r->metrics ? $r->metrics : DailyReportService::metrics($u, $day)),
            'deadline' => self::iso(DailyReportService::deadline($day)),
            'due' => DailyReportService::dueTime(),
            'min' => now()->subDays(DailyReportService::BACKFILL_DAYS)->toDateString(),
            'history' => DailyReport::query()->where('user_id', $u->id)->orderByDesc('report_date')->limit(20)->get()
                ->map(fn (DailyReport $h) => ['date' => $h->report_date->toDateString(), 'status' => $h->status, 'status_label' => DailyReport::STATUSES[$h->status] ?? $h->status, 'is_late' => (bool) $h->is_late])->values(),
        ]);
    }

    /** POST /api/staff/daily-report {date, achievements, challenges, plan_tomorrow, support_needed, submit} */
    public function saveDailyReport(Request $request, DailyReportService $svc): JsonResponse
    {
        $u = $this->me($request);
        abort_unless(TeamChat::ready(), 403);
        $d = $request->validate([
            'achievements' => ['nullable', 'string', 'max:5000'], 'challenges' => ['nullable', 'string', 'max:5000'],
            'plan_tomorrow' => ['nullable', 'string', 'max:5000'], 'support_needed' => ['nullable', 'string', 'max:5000'], 'submit' => ['nullable', 'boolean'],
        ]);
        $submit = $request->boolean('submit');
        $r = $svc->save($u, $this->reportDay($request), $d, $submit);

        return response()->json(['message' => $submit ? 'Report submitted' : 'Draft saved', 'report' => self::report($r)]);
    }
}
