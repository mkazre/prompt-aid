<?php

namespace App\Models\Marketing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** The do-not-email list: no marketing email goes to these addresses. */
class Suppression extends Model
{
    protected $table = 'mkt_suppressions';

    protected $guarded = ['id'];

    public const REASONS = ['unsubscribed' => 'Unsubscribed', 'bounced' => 'Bounced', 'complaint' => 'Complained', 'manual' => 'Added by staff'];

    public static function has(string $email): bool
    {
        return static::query()->where('email', Str::lower(trim($email)))->exists();
    }

    public static function add(string $email, string $reason = 'unsubscribed', ?string $source = null, ?int $by = null): void
    {
        $email = Str::lower(trim($email));
        if ($email === '' || static::query()->where('email', $email)->exists()) {
            return;
        }
        try {
            static::query()->create(['email' => $email, 'reason' => $reason, 'source' => $source ? mb_substr($source, 0, 190) : null, 'created_by' => $by]);
        } catch (\Illuminate\Database\QueryException) {
            // added at the same moment by another request
        }
    }
}
