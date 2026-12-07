<?php

namespace App\Models\Marketing;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A website sign-up form at /join/{slug}: each submission becomes a CRM lead tagged to the campaign. */
class SignupForm extends Model
{
    protected $table = 'mkt_forms';

    protected $guarded = ['id'];

    public const FIELDS = ['title' => 'Their position', 'phone' => 'Phone', 'segment' => 'Type of business', 'city' => 'Town / city', 'province' => 'Province', 'message' => 'Message'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'is_active' => 'boolean'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function sequence(): BelongsTo
    {
        return $this->belongsTo(Sequence::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function shows(string $field): bool
    {
        return in_array($field, $this->fields ?? [], true);
    }

    public function url(): string
    {
        return route('mkt.form.show', $this->slug);
    }
}
