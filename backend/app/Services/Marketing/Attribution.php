<?php

namespace App\Services\Marketing;

use App\Models\Marketing\Campaign;
use Illuminate\Http\Request;

/**
 * Which campaign brought a website visitor (?utm_campaign=code, a tracked email link or a campaign's sign-up form).
 * Kept in the visitor's existing session only, not in a separate cookie: the site's cookie notice promises no
 * advertising or tracking cookies, so attribution lasts for the visit.
 */
class Attribution
{
    public const KEY = 'mkt_campaign';

    public static function remember(int $campaignId): void
    {
        try {
            if (app()->bound('session') && ($r = request()) && $r->hasSession()) {
                $r->session()->put(self::KEY, $campaignId);
            }
        } catch (\Throwable) {
            // no session (console, API): nothing to remember
        }
    }

    public static function fromCode(?string $code): ?int
    {
        $code = strtolower(trim((string) $code));
        if ($code === '' || ! preg_match('/^[a-z0-9_-]{3,24}$/', $code) || ! Marketing::ready()) {
            return null;
        }

        return Campaign::query()->where('code', $code)->where('status', '!=', 'cancelled')->value('id');
    }

    /** The campaign for this request: the utm tag on the page, else the one remembered this visit. */
    public static function current(?Request $r = null): ?int
    {
        $r ??= request();
        if (! $r || ! Marketing::ready()) {
            return null;
        }
        if ($id = self::fromCode($r->query('utm_campaign'))) {
            return $id;
        }
        $v = $r->hasSession() ? $r->session()->get(self::KEY) : null;

        return is_numeric($v) && Campaign::query()->whereKey((int) $v)->exists() ? (int) $v : null;
    }
}
