<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Symfony\Component\Mime\Email;

/** A marketing email: HTML body plus the one-click unsubscribe headers mail providers look for. */
class MarketingMail extends Mailable
{
    use Queueable;

    public function __construct(public string $subjectLine, public string $bodyHtml, public ?string $unsubscribeUrl = null, public ?string $replyToAddress = null, public ?string $fromName = null) {}

    public function build(): static
    {
        $m = $this->subject($this->subjectLine)->html($this->bodyHtml);
        if ($this->fromName && config('mail.from.address')) {
            $m->from(config('mail.from.address'), $this->fromName);
        }
        if ($this->replyToAddress) {
            $m->replyTo($this->replyToAddress);
        }
        if ($this->unsubscribeUrl) {
            $url = $this->unsubscribeUrl;
            $m->withSymfonyMessage(function (Email $e) use ($url) {
                $e->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$url.'>');
                $e->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
        }

        return $m;
    }
}
