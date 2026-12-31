<?php

namespace EyeBeam\Tests\Fixtures\Library;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookArrived extends Notification
{
    /**
     * @return list<string>
     */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage)->line('A book arrived.');
    }
}
