<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\WorkflowAlert;
use App\Support\Messaging\Messaging;
use App\Support\Messaging\WhatsAppCloud;
use Illuminate\Notifications\Notification;

/** Sends a WorkflowAlert as a WhatsApp template message. Failures are logged in message_logs and never thrown. */
class WhatsAppChannel
{
    public function __construct(private WhatsAppCloud $whatsapp) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notification instanceof WorkflowAlert || ! $notifiable instanceof User) {
            return;
        }
        $to = Messaging::normalise($notifiable->phone);
        if (! $to) {
            return;
        }
        $result = $this->whatsapp->send($to, $notification->subject, $notification->body.' '.$notification->url);
        Messaging::log('whatsapp', $notifiable, $to, $notification->subject, $result);
    }
}
