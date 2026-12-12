<?php

namespace App\Services\Team;

use App\Models\Crm\Department;
use App\Models\Team\Announcement;
use App\Models\Team\AnnouncementRead;
use App\Models\User;
use App\Services\Crm\Crm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Official notices from the Chairperson / Executive Director to the whole team or one department. */
class AnnouncementService
{
    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    public static function canPublish(?User $u): bool
    {
        return $u && $u->status === 'active' && TeamChat::ready() && $u->hasPermission(TeamChat::ANNOUNCE);
    }

    /** Live announcements this person should see (publishers also see their own targeted ones). */
    public static function visibleTo(User $u): Builder
    {
        $deptIds = Department::query()->where(fn ($q) => $q->where('head_id', $u->id)->orWhereHas('members', fn ($m) => $m->where('users.id', $u->id)))->pluck('id');

        return Announcement::query()->where('published_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('department_id')->orWhereIn('department_id', $deptIds)->orWhere('published_by', $u->id)
                ->when(self::canPublish($u), fn ($w) => $w->orWhereNotNull('department_id')));
    }

    /** Who an announcement is for. */
    public static function audience(Announcement $a): Collection
    {
        $users = User::query()->where('status', 'active')->whereNotIn('role', Crm::NO_CRM_ROLES)->get()->filter(fn (User $u) => TeamChat::can($u));
        if ($a->department_id) {
            $d = Department::query()->with('members:id')->find($a->department_id);
            $ids = $d ? $d->members->pluck('id')->push($d->head_id)->filter()->all() : [];
            $users = $users->filter(fn (User $u) => in_array($u->id, $ids, true));
        }

        return $users->values();
    }

    public function publish(array $d, User $by): Announcement
    {
        if (! self::canPublish($by)) {
            $this->fail('title', 'Only the Chairperson or Executive Director publishes announcements.');
        }
        $title = trim((string) ($d['title'] ?? ''));
        $body = trim((string) ($d['body'] ?? ''));
        if (mb_strlen($title) < 3) {
            $this->fail('title', 'Give the announcement a title.');
        }
        if (mb_strlen($body) < 5) {
            $this->fail('body', 'Write the announcement.');
        }
        TeamChat::guardPersonalData($title.' '.$body);
        $dept = ! empty($d['department_id']) ? Department::query()->find((int) $d['department_id']) : null;
        if (! empty($d['department_id']) && ! $dept) {
            $this->fail('department_id', 'That department does not exist.');
        }
        $expires = ! empty($d['expires_at']) ? Carbon::parse($d['expires_at']) : null;
        if ($expires && $expires->lte(now())) {
            $this->fail('expires_at', 'Choose a time in the future, or leave it empty.');
        }
        $priority = array_key_exists($d['priority'] ?? '', Announcement::PRIORITIES) ? $d['priority'] : 'normal';
        $a = Announcement::query()->create(['title' => mb_substr($title, 0, 150), 'body' => mb_substr($body, 0, 10000), 'department_id' => $dept?->id,
            'priority' => $priority, 'requires_ack' => (bool) ($d['requires_ack'] ?? false), 'published_by' => $by->id, 'published_at' => now(), 'expires_at' => $expires]);
        Crm::notify(self::audience($a)->reject(fn (User $u) => $u->id === $by->id), ($priority === 'important' ? 'Important: ' : 'Announcement: ').$a->title,
            mb_strimwidth(strip_tags($a->body), 0, 140, '…'), \App\Filament\Pages\Team\AnnouncementsPage::getUrl(panel: 'admin'),
            $priority === 'important' ? 'danger' : 'warning', 'heroicon-o-megaphone');

        return $a;
    }

    public function withdraw(Announcement $a, User $by): void
    {
        if (! self::canPublish($by)) {
            $this->fail('announcement', 'Only the Chairperson or Executive Director can withdraw announcements.');
        }
        $a->forceFill(['expires_at' => now()])->save();
    }

    /** Marks everything this person can see as read. */
    public function markAllRead(User $u): void
    {
        foreach (self::visibleTo($u)->pluck('id') as $id) {
            AnnouncementRead::query()->firstOrCreate(['announcement_id' => $id, 'user_id' => $u->id], ['read_at' => now()]);
        }
    }

    public function acknowledge(Announcement $a, User $u): void
    {
        if (! self::visibleTo($u)->whereKey($a->id)->exists()) {
            $this->fail('announcement', 'This announcement is not for you or has expired.');
        }
        $r = AnnouncementRead::query()->firstOrCreate(['announcement_id' => $a->id, 'user_id' => $u->id], ['read_at' => now()]);
        if (! $r->acknowledged_at) {
            $r->forceFill(['acknowledged_at' => now(), 'read_at' => $r->read_at ?? now()])->save();
        }
    }

    public static function unreadCount(?User $u): int
    {
        if (! $u || ! TeamChat::ready()) {
            return 0;
        }

        return self::visibleTo($u)->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $u->id))->count();
    }

    /** Still waiting for this person's "I have read and understood". */
    public static function pendingAck(?User $u): int
    {
        if (! $u || ! TeamChat::ready()) {
            return 0;
        }

        return self::visibleTo($u)->where('requires_ack', true)->where(fn ($q) => $q->whereNull('published_by')->orWhere('published_by', '!=', $u->id))
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $u->id)->whereNotNull('acknowledged_at'))->count();
    }

    /** @return array{audience: int, read: int, acknowledged: int, missing: list<string>} */
    public static function stats(Announcement $a): array
    {
        $aud = self::audience($a)->reject(fn (User $u) => $u->id === $a->published_by);
        $reads = AnnouncementRead::query()->where('announcement_id', $a->id)->get()->keyBy('user_id');

        return ['audience' => $aud->count(), 'read' => $aud->filter(fn ($u) => isset($reads[$u->id]))->count(),
            'acknowledged' => $aud->filter(fn ($u) => $reads[$u->id]?->acknowledged_at ?? false)->count(),
            'missing' => $aud->filter(fn ($u) => $a->requires_ack ? ! ($reads[$u->id]?->acknowledged_at ?? false) : ! isset($reads[$u->id]))->pluck('name')->values()->all()];
    }
}
