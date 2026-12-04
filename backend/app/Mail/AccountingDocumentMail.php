<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/** An accounting document (invoice, quote, credit note, statement…) sent as a styled HTML email. */
class AccountingDocumentMail extends Mailable
{
    use Queueable;

    public function __construct(public string $subjectLine, public string $bodyHtml, public ?string $replyToAddress = null) {}

    public function build(): static
    {
        $m = $this->subject($this->subjectLine)->html($this->bodyHtml);
        if ($this->replyToAddress) {
            $m->replyTo($this->replyToAddress);
        }

        return $m;
    }
}
