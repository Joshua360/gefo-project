<?php

namespace App\Modules\BusinessProcesses\Notices;

use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A notice's email, from its record: the same subject and lines the bell
 * shows, every line as plain text, and a button to the page it opens.
 */
final class NoticeEmail extends Notification
{
    /** @param  string  $siteUrl  the site's own address (APP_URL), never one a request claimed */
    public function __construct(
        public readonly NoticeDelivery $delivery,
        private readonly string $siteUrl,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->delivery->subject);

        foreach ($this->delivery->lines() as $line) {
            $mail->line(MailText::literal($line));
        }

        if ($this->delivery->url !== null) {
            $mail->action($this->delivery->notice->actionLabel(), rtrim($this->siteUrl, '/').$this->delivery->url);
        }

        return $mail;
    }
}
