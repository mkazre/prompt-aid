<?php

namespace App\Support;

use App\Models\ThemeSetting;

/**
 * Which website design is live: 'premium' (2026 re-skin) or 'classic' (the original look).
 * Switched by super admins at /staff → Site → Theme → Website design.
 * The classic views live in resources/views/classic and are kept intact.
 */
class SiteTheme
{
    public const OPTIONS = [
        'premium' => 'Premium (2026)',
        'classic' => 'Classic (original design)',
    ];

    public static function current(): string
    {
        try {
            $v = ThemeSetting::get('site_design', 'premium');
        } catch (\Throwable) {
            $v = 'premium';
        }

        return array_key_exists((string) $v, self::OPTIONS) ? (string) $v : 'premium';
    }

    public static function premium(): bool
    {
        return self::current() === 'premium';
    }

    /** Optional image slot: public/assets/img/site/{name}. Returns the URL when the file exists. */
    public static function img(string $name): ?string
    {
        foreach (['webp', 'png', 'jpg'] as $ext) {
            if (is_file(public_path("assets/img/site/{$name}.{$ext}"))) {
                return asset("assets/img/site/{$name}.{$ext}");
            }
        }

        return null;
    }
}
