<?php

namespace App\Services\Marketing;

use App\Mail\MarketingMail;
use App\Models\Accounting\AccountingSetting;
use App\Models\Marketing\Message;
use App\Services\Accounting\DocumentMailer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Turns an editor body into the email that goes out: merge fields, tracked links (with utm_ tags on our own site),
 * an open pixel, and the footer with who we are, why they get it and the unsubscribe link.
 */
class MarketingMailer
{
    public const MERGE_FIELDS = ['{first_name}' => 'First name (or "there")', '{name}' => 'Full name', '{company}' => 'Business name'];

    public static function configured(): bool
    {
        return DocumentMailer::mailConfigured();
    }

    /** Strip anything that runs code: the editor is staff-only, but a pasted snippet should never carry a script into a customer's inbox. */
    public static function clean(?string $html): string
    {
        $html = (string) $html;
        $html = preg_replace('#<(script|iframe|object|embed|style|form)\b[^>]*>.*?</\1\s*>#is', '', $html);
        $html = preg_replace('#<(script|iframe|object|embed|link|meta|form|input)\b[^>]*/?>#is', '', $html);
        $html = preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
        $html = preg_replace('#(href|src)\s*=\s*(["\'])\s*(javascript|vbscript|data):[^"\']*\2#i', '$1="#"', $html);

        return trim($html);
    }

    public static function merge(string $text, array $to, bool $html = true): string
    {
        $esc = fn ($v) => $html ? e((string) $v) : (string) $v;
        $first = trim((string) ($to['first_name'] ?? '')) ?: 'there';

        return strtr($text, [
            '{first_name}' => $esc($first), '{name}' => $esc(trim((string) ($to['name'] ?? '')) ?: $first),
            '{company}' => $esc(trim((string) ($to['company'] ?? '')) ?: 'your business'),
        ]);
    }

    public static function signature(string $token, string $url): string
    {
        return substr(hash_hmac('sha256', $token.'|'.$url, (string) config('app.key')), 0, 20);
    }

    public static function clickUrl(string $token, string $url): string
    {
        return route('mkt.click', ['token' => $token, 'u' => $url, 's' => self::signature($token, $url)]);
    }

    /** utm_ tags on links to our own website, so a visit from the email is attributed to the campaign. */
    public static function tag(string $url, ?string $code): string
    {
        $host = parse_url(config('app.url'), PHP_URL_HOST);
        if (! $code || ! $host || parse_url($url, PHP_URL_HOST) !== $host || str_contains($url, 'utm_campaign=')) {
            return $url;
        }
        $hash = '';
        if (str_contains($url, '#')) {
            [$url, $hash] = explode('#', $url, 2);
            $hash = '#'.$hash;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'utm_source=email&utm_medium=email&utm_campaign='.rawurlencode($code).$hash;
    }

    /** The full HTML for one person. With no message (a test send) links are tagged but not tracked. */
    public function render(string $body, array $to, ?Message $m, ?string $campaignCode, string $why, ?string $preheader = null): string
    {
        $body = self::merge(self::clean($body), $to);
        $body = preg_replace_callback('#href\s*=\s*(["\'])(https?://[^"\']+)\1#i', function ($x) use ($m, $campaignCode) {
            $url = html_entity_decode($x[2], ENT_QUOTES);
            $url = self::tag($url, $campaignCode);

            return 'style="color:#D0211C" href="'.e($m ? self::clickUrl($m->token, $url) : $url).'"';
        }, $body);
        $s = Marketing::sender();
        $unsub = $m ? route('mkt.unsubscribe', $m->token) : url('/');
        $pixel = $m ? '<img src="'.e(route('mkt.open', $m->token)).'" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0">' : '';
        $pre = $preheader ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0">'.e(self::merge($preheader, $to, false)).'</div>' : '';

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
            .'<body style="margin:0;background:#f4f5f7;padding:24px 12px">'.$pre
            .'<div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e6e8ee">'
            .'<div style="height:5px;background:#D0211C"></div>'
            .'<div style="padding:28px 30px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#101012">'.$body.'</div></div>'
            .'<div style="max-width:600px;margin:14px auto 0;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#6E6A62;text-align:center">'
            .e($why).'<br>'.e($s['name']).($s['address'] !== '' ? ' · '.e(preg_replace('/\s*\n\s*/', ', ', $s['address'])) : '')
            .'<br><a href="'.e($unsub).'" style="color:#6E6A62">Unsubscribe</a> from Prompt Aid marketing emails.</div>'
            .$pixel.'</body></html>';
    }

    public function send(string $email, string $subject, string $html, ?string $unsubscribeUrl): void
    {
        $s = Marketing::sender();
        Mail::to($email)->send(new MarketingMail($subject, $html, $unsubscribeUrl, AccountingSetting::current()->email_reply_to ?: ($s['email'] ?: null), $s['name']));
    }

    /** Why this person gets the email (shown in the footer). */
    public static function why(string $type): string
    {
        return match ($type) {
            'subscriber' => 'You get this because you signed up for the Prompt Aid newsletter.',
            'person', 'contact' => 'You get this because your business works with Prompt Aid.',
            default => 'You get this because you asked Prompt Aid to contact you about our services.',
        };
    }

    public static function newToken(): string
    {
        return Str::random(40);
    }
}
