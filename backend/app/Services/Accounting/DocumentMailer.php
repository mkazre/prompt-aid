<?php

namespace App\Services\Accounting;

use App\Http\Controllers\Accounting\PrintController;
use App\Mail\AccountingDocumentMail;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Contact;
use App\Models\Accounting\Estimate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Emails invoices, quotes, purchase orders, credit notes and statements as HTML (the same layout as Print / PDF). */
class DocumentMailer
{
    public const LABELS = ['invoice' => 'Invoice', 'bill' => 'Bill', 'quote' => 'Quotation', 'purchase_order' => 'Purchase order',
        'credit_note' => 'Credit note', 'supplier_credit' => 'Supplier credit note'];

    public static function mailConfigured(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null, ''], true);
    }

    public function sendDocument(string $kind, int $id, string $to, ?string $message = null, ?string $cc = null): void
    {
        $doc = PrintController::findDocument($kind, $id);
        $html = app(PrintController::class)->documentView($kind, $id)->render();
        $company = app(PrintController::class)->company()['company_name'] ?: 'Prompt Aid';
        $this->send($to, $cc, self::LABELS[$kind].' '.$doc->number.' from '.$company, $this->wrap($html, $message));

        $updates = ['emailed_at' => now()];
        if ($doc instanceof Estimate && $doc->status === 'draft') {
            $updates['status'] = 'sent';
        }
        $doc->update($updates);
    }

    public function sendStatement(Contact $contact, string $to, string $from, string $toDate, ?string $message = null): void
    {
        $req = Request::create('/', 'GET', ['from' => $from, 'to' => $toDate]);
        $html = app(PrintController::class)->statementView($req, $contact->id)->render();
        $company = app(PrintController::class)->company()['company_name'] ?: 'Prompt Aid';
        $this->send($to, null, 'Statement from '.$company, $this->wrap($html, $message));
    }

    private function wrap(string $html, ?string $message): string
    {
        $message = trim((string) ($message ?? AccountingSetting::current()->email_message));
        // Drop the on-screen "Print" bar and put the covering message on top.
        $html = preg_replace('#<div class="bar">.*?</div>#s', '', $html, 1);
        if ($message !== '') {
            $note = '<div style="max-width:820px;margin:24px auto 0;font-family:Arial,sans-serif;font-size:14px;line-height:1.6;white-space:pre-line">'.e($message).'</div>';
            $html = preg_replace('#<body>#', '<body>'.$note, $html, 1);
        }

        return $html;
    }

    private function send(string $to, ?string $cc, string $subject, string $html): void
    {
        $emails = array_filter(array_map('trim', preg_split('/[,;]/', $to)));
        foreach ($emails as $e) {
            if (! filter_var($e, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['to' => '"'.$e.'" is not a valid email address.']);
            }
        }
        if (! $emails) {
            throw ValidationException::withMessages(['to' => 'Enter an email address.']);
        }
        $mail = Mail::to($emails);
        if ($cc && filter_var(trim($cc), FILTER_VALIDATE_EMAIL)) {
            $mail->cc(trim($cc));
        }
        $mail->send(new AccountingDocumentMail($subject, $html, AccountingSetting::current()->email_reply_to));
    }
}
