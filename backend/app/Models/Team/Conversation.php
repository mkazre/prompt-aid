<?php

namespace App\Models\Team;

use App\Models\Crm\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A team chat: a direct chat between two people, or a department's group chat. */
class Conversation extends Model
{
    protected $table = 'team_conversations';

    protected $guarded = ['id'];

    public const TYPES = ['direct' => 'Direct', 'department' => 'Department'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class, 'conversation_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_members', 'conversation_id', 'user_id')->withPivot(['last_read_at']);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }

    /** What the person sees as the chat's name. */
    public function titleFor(?User $viewer): string
    {
        if ($this->type === 'department') {
            return ($this->department?->name ?? 'Department').' · team chat';
        }
        $names = $this->users->reject(fn (User $u) => $viewer && $u->id === $viewer->id)->pluck('name');

        return $names->implode(', ') ?: 'Direct chat';
    }

    /** For oversight lists: both people's names, or the department. */
    public function label(): string
    {
        return $this->type === 'department' ? ($this->department?->name ?? 'Department').' · team chat' : $this->users->pluck('name')->implode(' ↔ ');
    }
}
