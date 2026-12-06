<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class InquiryReceived extends Mailable
{
    public function __construct(public string $inboxUrl, public string $language) {}

    public function build(): static
    {
        return $this->subject(__('inquiries.mail_subject', [], $this->language))->text('mail.inquiry');
    }
}
