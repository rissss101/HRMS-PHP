<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

// An already rendered HTML email (see resources/views/mail/notification.blade.php).
class HtmlNotification extends Mailable
{
    public function __construct(string $subjectLine, public string $htmlBody)
    {
        $this->subject($subjectLine);
    }

    public function build(): static
    {
        return $this->html($this->htmlBody);
    }
}
