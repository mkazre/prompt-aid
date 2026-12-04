<?php

namespace App\Services\Crm;

use App\Http\Controllers\Accounting\PrintController;
use App\Mail\AccountingDocumentMail;
use App\Models\Accounting\AccountingSetting;
use App\Services\Accounting\DocumentMailer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Emails a proposal or contract link (the document itself stays on the website, so it is always the latest version). */
class CrmMailer
{
    public static function configured(): bool
    {
        return DocumentMailer::mailConfigured();
    }

    public function sendLink(string $to, string $subject, string $intro, string $buttonLabel, string $url, ?string $message = null): void
    {
        $to = trim($to);
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['to' => '"'.$to.'" is not a valid email address.']);
        }
        $company = app(PrintController::class)->company()['company_name'] ?: 'Prompt Aid';
        $html = '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.6;color:#101012;max-width:560px;margin:24px auto">'
            .($message ? '<p style="white-space:pre-line">'.e($message).'</p>' : '')
            .'<p>'.e($intro).'</p>'
            .'<p style="margin:28px 0"><a href="'.e($url).'" style="background:#D0211C;color:#fff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold">'.e($buttonLabel).'</a></p>'
            .'<p style="color:#6E6A62;font-size:13px">Or copy this link into your browser:<br>'.e($url).'</p>'
            .'<p style="color:#6E6A62;font-size:13px">'.e($company).'</p></div>';
        Mail::to($to)->send(new AccountingDocumentMail($subject, $html, AccountingSetting::current()->email_reply_to));
    }
}
