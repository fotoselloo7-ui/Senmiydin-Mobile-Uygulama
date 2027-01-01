<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

/** Sent straight away (never queued) from the admin panel, so the administrator sees the real SMTP result. */
class SmtpTest extends Mailable
{
    public function build(): static
    {
        return $this->subject('SenMiydin? test e-postası')->text('mail.smtp_test');
    }
}
