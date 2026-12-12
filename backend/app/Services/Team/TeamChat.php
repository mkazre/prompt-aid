<?php

namespace App\Services\Team;

use App\Models\AuditLog;
use App\Models\Crm\Department;
use App\Models\Setting;
use App\Models\Team\Conversation;
use App\Models\Team\Flag;
use App\Models\Team\Member;
use App\Models\Team\Message;
use App\Models\User;
use App\Services\Crm\Crm;
use App\Services\Field\Field;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Team chat for the officers: direct chats and department group chats. Text, file names and file contents are
 * encrypted at rest (HTTPS covers transit). Management oversight is allowed under company policy, but every
 * review needs a reason and is written to the (read-only) audit log; everyone is told on the chat screen.
 */
class TeamChat
{
    public const GROUP = 'Officers';

    /** Chairperson / ED: review any team chat (each review logged with a reason), handle flagged messages. */
    public const OVERSEE = 'team-chat.oversee';

    /** Chairperson / ED: publish official announcements. */
    public const ANNOUNCE = 'announcements.publish';

    public const AUDIT_TYPE = 'team-chat';

    public const FILE_DISK = 'local';

    public const FILE_TYPES = 'pdf,jpg,jpeg,png,heic,doc,docx,xls,xlsx,csv,txt';

    /** How long a review lets the reviewer keep reading the same chat (and open its files). */
    public const REVIEW_HOURS = 8;

    public const POLICY = 'Official work channel. Do not share patient health information or ID numbers here. Under company policy, the Chairperson and Executive Director may review team chats; every review is logged with a reason.';

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = Schema::hasTable('team_messages') && Schema::hasTable('officer_daily_reports');
            } catch (\Throwable) {
                $ok = false;
            }
        }

        return $ok;
    }

    /** Field staff (sales and CRM officers) plus management who publish or oversee. */
    public static function can(?User $u = null): bool
    {
        $u ??= Auth::user();

        return $u && $u->status === 'active' && self::ready() && (Field::can($u) || $u->hasPermission(self::OVERSEE) || $u->hasPermission(self::ANNOUNCE));
    }

    public static function canOversee(?User $u = null): bool
    {
        $u ??= Auth::user();

        return $u && $u->status === 'active' && self::ready() && $u->hasPermission(self::OVERSEE);
    }

    /** People someone can start a direct chat with. */
    public static function people(User $me): array
    {
        return User::query()->where('status', 'active')->whereKeyNot($me->id)->whereNotIn('role', Crm::NO_CRM_ROLES)->orderBy('name')->get()
            ->filter(fn (User $u) => self::can($u))->pluck('name', 'id')->all();
    }

    /** One group chat per active department; its members are the department's officers and head. */
    public function syncDepartments(): void
    {
        foreach (Department::query()->where('is_active', true)->with('members:id')->get() as $d) {
            $c = Conversation::query()->firstOrCreate(['type' => 'department', 'department_id' => $d->id]);
            $want = $d->members->pluck('id')->push($d->head_id)->filter()->unique();
            $have = Member::query()->where('conversation_id', $c->id)->pluck('user_id');
            foreach ($want->diff($have) as $uid) {
                // New members start "read up to now" so years of history are not all unread.
                Member::query()->create(['conversation_id' => $c->id, 'user_id' => $uid, 'last_read_at' => now()]);
            }
            $gone = $have->diff($want);
            if ($gone->isNotEmpty()) {
                Member::query()->where('conversation_id', $c->id)->whereIn('user_id', $gone)->delete();
            }
        }
    }

    /** @return Collection<int, Conversation> with ->unread set, newest first */
    public function conversationsFor(User $u): Collection
    {
        $this->syncDepartments();
        $list = Conversation::query()->whereHas('members', fn ($q) => $q->where('user_id', $u->id))->with(['users:id,name', 'department:id,name'])
            ->orderByRaw('last_message_at IS NULL')->orderByDesc('last_message_at')->orderBy('id')->get();
        $unread = self::unreadByConversation($u);
        foreach ($list as $c) {
            $c->unread = (int) ($unread[$c->id] ?? 0);
        }

        return $list;
    }

    /** @return array<int, int> conversation id => unread messages from others */
    public static function unreadByConversation(User $u): array
    {
        return DB::table('team_members as m')->join('team_messages as x', 'x.conversation_id', '=', 'm.conversation_id')
            ->where('m.user_id', $u->id)->whereNull('x.removed_at')->where(fn ($q) => $q->whereNull('x.user_id')->orWhere('x.user_id', '!=', $u->id))
            ->where(fn ($q) => $q->whereNull('m.last_read_at')->orWhereColumn('x.created_at', '>', 'm.last_read_at'))
            ->groupBy('m.conversation_id')->selectRaw('m.conversation_id, COUNT(*) as n')->pluck('n', 'm.conversation_id')->map(fn ($n) => (int) $n)->all();
    }

    public static function unreadTotal(?User $u): int
    {
        return $u && self::ready() ? array_sum(self::unreadByConversation($u)) : 0;
    }

    public static function isMember(Conversation $c, ?User $u): bool
    {
        return $u && Member::query()->where('conversation_id', $c->id)->where('user_id', $u->id)->exists();
    }

    /** Find or start the direct chat between two people. */
    public function direct(User $me, User $other): Conversation
    {
        if (! self::can($me) || ! self::can($other)) {
            $this->fail('user_id', 'Team chat is for officers and management.');
        }
        if ($me->id === $other->id) {
            $this->fail('user_id', 'Choose someone else.');
        }
        $key = min($me->id, $other->id).'-'.max($me->id, $other->id);

        return DB::transaction(function () use ($key, $me, $other) {
            $c = Conversation::query()->firstOrCreate(['direct_key' => $key], ['type' => 'direct', 'created_by' => $me->id]);
            foreach ([$me, $other] as $u) {
                Member::query()->firstOrCreate(['conversation_id' => $c->id, 'user_id' => $u->id]);
            }

            return $c;
        });
    }

    /** Refuses text that looks like a South African ID number (valid date and check digit). */
    public static function guardPersonalData(string $text): void
    {
        if (preg_match_all('/(?<!\d)(\d{2})(\d{2})(\d{2})(\d{7})(?!\d)/', preg_replace('/(?<=\d)[ -](?=\d)/', '', $text), $m, PREG_SET_ORDER)) {
            foreach ($m as $g) {
                $month = (int) $g[2];
                $day = (int) $g[3];
                if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
                    continue;
                }
                $digits = $g[0];
                $sum = 0;
                for ($i = 0; $i < 13; $i++) {
                    $d = (int) $digits[12 - $i];
                    if ($i % 2 === 1) {
                        $d *= 2;
                        $d = $d > 9 ? $d - 9 : $d;
                    }
                    $sum += $d;
                }
                if ($sum % 10 === 0) {
                    throw ValidationException::withMessages(['body' => 'That looks like an ID number. Don\'t share patient or personal details in team chat: refer to the record in the system instead.']);
                }
            }
        }
    }

    public function send(Conversation $c, User $by, ?string $body, ?UploadedFile $file = null): Message
    {
        if (! self::can($by) || ! self::isMember($c, $by)) {
            $this->fail('body', 'You are not in this chat.');
        }
        $body = trim((string) $body);
        if ($body === '' && ! $file) {
            $this->fail('body', 'Write a message or attach a file.');
        }
        if (mb_strlen($body) > 4000) {
            $this->fail('body', 'Keep messages under 4,000 characters.');
        }
        self::guardPersonalData($body);
        $path = null;
        $name = null;
        if ($file) {
            $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
            if (! in_array($ext, explode(',', self::FILE_TYPES), true)) {
                $this->fail('file', 'Attach a PDF, picture, Word, Excel, CSV or text file.');
            }
            if ($file->getSize() > 10 * 1024 * 1024) {
                $this->fail('file', 'Files can be up to 10 MB.');
            }
            $name = trim(basename(str_replace('\\', '/', (string) $file->getClientOriginalName())));
            if ($name === '' || ! mb_check_encoding($name, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $name) || ! str_ends_with(strtolower($name), '.'.$ext)) {
                $name = 'attachment.'.$ext;
            }
            $name = mb_substr($name, 0, 190);
            $path = 'team-chat/'.$c->id.'/'.Str::uuid().'.'.$ext.'.enc';
            Storage::disk(self::FILE_DISK)->put($path, Crypt::encryptString((string) file_get_contents($file->getRealPath())));
        }

        $m = DB::transaction(function () use ($c, $by, $body, $path, $name) {
            $m = Message::query()->create(['conversation_id' => $c->id, 'user_id' => $by->id, 'body' => $body !== '' ? $body : null, 'file_path' => $path, 'original_name' => $name]);
            $c->forceFill(['last_message_at' => $m->created_at])->save();
            Member::query()->where('conversation_id', $c->id)->where('user_id', $by->id)->update(['last_read_at' => $m->created_at]);

            return $m;
        });
        $this->alert($c, $m, $by);

        return $m;
    }

    /** One bell alert per unread burst: only people who have read the chat since their last alert. */
    private function alert(Conversation $c, Message $m, User $by): void
    {
        $due = Member::query()->where('conversation_id', $c->id)->where('user_id', '!=', $by->id)
            ->where(fn ($q) => $q->whereNull('notified_at')->orWhereColumn('last_read_at', '>=', 'notified_at'))->with('user')->get();
        if ($due->isEmpty()) {
            return;
        }
        $c->loadMissing(['department', 'users']);
        $title = $c->type === 'department' ? $by->name.' in '.($c->department?->name ?? 'your department') : 'Message from '.$by->name;
        Crm::notify($due->pluck('user')->filter(), $title, mb_strimwidth($m->body ?? ('Sent a file: '.$m->original_name), 0, 120, '…'),
            \App\Filament\Pages\Team\TeamChatPage::getUrl(['c' => $c->id], panel: 'admin'), 'info', 'heroicon-o-chat-bubble-left-right');
        Member::query()->whereIn('id', $due->pluck('id'))->update(['notified_at' => now()]);
    }

    public function markRead(Conversation $c, User $u): void
    {
        Member::query()->where('conversation_id', $c->id)->where('user_id', $u->id)->update(['last_read_at' => now()]);
    }

    /** The sender takes back their own message (within a day). The text is kept for any flag or review. */
    public function remove(Message $m, User $by): void
    {
        if ($m->user_id !== $by->id) {
            $this->fail('message', 'You can only remove your own messages.');
        }
        if ($m->created_at->lt(now()->subDay())) {
            $this->fail('message', 'Messages can be removed within a day of sending.');
        }
        $m->forceFill(['removed_at' => now(), 'removed_by' => $by->id])->save();
    }

    public function flag(Message $m, User $by, string $reason, ?string $note = null): Flag
    {
        if (! self::isMember($m->conversation, $by)) {
            $this->fail('reason', 'You are not in this chat.');
        }
        if ($m->user_id === $by->id) {
            $this->fail('reason', 'You cannot report your own message. Remove it instead.');
        }
        if (! array_key_exists($reason, Flag::REASONS)) {
            $this->fail('reason', 'Choose why you are reporting it.');
        }
        if (Flag::query()->where('message_id', $m->id)->where('user_id', $by->id)->exists()) {
            $this->fail('reason', 'You have already reported this message.');
        }
        $f = Flag::query()->create(['message_id' => $m->id, 'user_id' => $by->id, 'reason' => $reason, 'status' => 'open', 'note' => $note ? mb_substr(trim($note), 0, 2000) : null]);
        $overseers = User::query()->where('status', 'active')->get()->filter(fn (User $u) => self::canOversee($u) && $u->id !== $m->user_id);
        Crm::notify($overseers, 'A team chat message was reported', Flag::REASONS[$reason],
            \App\Filament\Pages\Team\ChatOversightPage::getUrl(panel: 'admin'), 'danger', 'heroicon-o-flag');

        return $f;
    }

    public function resolveFlag(Flag $f, User $by, string $status, ?string $note): Flag
    {
        if (! self::canOversee($by)) {
            $this->fail('status', 'Only the Chairperson or Executive Director handles reports.');
        }
        if (! in_array($status, ['actioned', 'dismissed'], true)) {
            $this->fail('status', 'Choose what was done.');
        }
        if (mb_strlen(trim((string) $note)) < 5) {
            $this->fail('outcome_note', 'Say what was done (kept on record).');
        }
        $f->forceFill(['status' => $status, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'outcome_note' => mb_substr(trim($note), 0, 2000)])->save();
        self::audit('flag-resolved', $f->message?->conversation_id ?? 0, ['flag' => $f->id, 'status' => $status, 'note' => $f->outcome_note, 'chat' => $f->message?->conversation?->label() ?? 'a removed chat'], $by);
        if ($f->user) {
            Crm::notify($f->user, 'Your report on a team chat message was handled', Flag::STATUSES[$status], null, 'success', 'heroicon-o-flag');
        }

        return $f;
    }

    /** Management review of a chat they are not in: needs a reason, written to the audit log. */
    public function review(Conversation $c, User $by, ?string $reason): void
    {
        if (! self::canOversee($by)) {
            $this->fail('reason', 'Only the Chairperson or Executive Director may review team chats.');
        }
        $reason = trim((string) $reason);
        if (mb_strlen($reason) < 10) {
            $this->fail('reason', 'Give the reason for this review (at least 10 characters). It is kept on record.');
        }
        self::audit('reviewed', $c->id, ['reason' => mb_substr($reason, 0, 500), 'chat' => $c->label()], $by);
    }

    public static function reviewedRecently(Conversation $c, ?User $by): bool
    {
        return $by && self::canOversee($by) && AuditLog::query()->where('auditable_type', self::AUDIT_TYPE)->where('auditable_id', $c->id)
            ->where('user_id', $by->id)->where('event', 'reviewed')->where('created_at', '>=', now()->subHours(self::REVIEW_HOURS))->exists();
    }

    public static function canRead(Conversation $c, ?User $u): bool
    {
        return self::isMember($c, $u) || self::reviewedRecently($c, $u);
    }

    private static function audit(string $event, int $id, array $values, ?User $by = null): void
    {
        AuditLog::query()->create(['user_id' => $by?->id ?? Auth::id(), 'event' => $event, 'auditable_type' => self::AUDIT_TYPE, 'auditable_id' => $id,
            'old_values' => null, 'new_values' => $values, 'ip' => Request::ip()]);
    }

    /** Download a chat file (decrypted) for a member, or a reviewer inside their review window. */
    public static function fileResponse(Message $m, ?User $u)
    {
        abort_unless($m->file_path && $m->conversation && self::canRead($m->conversation, $u), 404);
        $disk = Storage::disk(self::FILE_DISK);
        abort_unless($disk->exists($m->file_path), 404);
        $data = Crypt::decryptString($disk->get($m->file_path));
        $name = $m->original_name ?: 'file';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'heic' => 'image/heic', 'txt' => 'text/plain', 'csv' => 'text/csv'][$ext] ?? 'application/octet-stream';
        $inline = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true);

        return response($data, 200, ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.str_replace(['"', '\\', "\r", "\n"], '', $name).'"']);
    }

    public static function retentionDays(): int
    {
        return min(max((int) Setting::get('team_chat_retention_days', 1095), 365), 3650);
    }

    public function saveRetention(int $days, User $by): void
    {
        if (! self::canOversee($by)) {
            $this->fail('days', 'Only the Chairperson or Executive Director sets this.');
        }
        if ($days < 365 || $days > 3650) {
            $this->fail('days', 'Keep chats between 1 and 10 years.');
        }
        Setting::set('team_chat_retention_days', $days);
        self::audit('retention-changed', 0, ['days' => $days], $by);
    }

    /** Retention schedule: delete messages (and their files) older than the retention period. Open reports keep theirs. */
    public function purge(): int
    {
        $cut = now()->subDays(self::retentionDays());
        $n = 0;
        Message::query()->where('created_at', '<', $cut)->whereDoesntHave('flags', fn ($q) => $q->where('status', 'open'))->orderBy('id')
            ->chunkById(200, function ($rows) use (&$n) {
                foreach ($rows as $m) {
                    if ($m->file_path) {
                        Storage::disk(self::FILE_DISK)->delete($m->file_path);
                    }
                }
                $n += Message::query()->whereIn('id', $rows->pluck('id'))->delete();
            });

        return $n;
    }
}
