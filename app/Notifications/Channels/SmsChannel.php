<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\WorkflowAlert;
use App\Support\Messaging\AfricasTalkingSms;
use App\Support\Messaging\Messaging;
use Illuminate\Notifications\Notification;

/** Sends a WorkflowAlert as an SMS. Failures are logged in message_logs and never thrown. */
class SmsChannel
{
    public function __construct(private AfricasTalkingSms $sms) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notification instanceof WorkflowAlert || ! $notifiable instanceof User) {
            return;
        }
        $to = Messaging::normalise($notifiable->phone);
        if (! $to) {
            return;
        }
        $result = $this->sms->send($to, Messaging::smsText($notification->subject, $notification->body, $notification->url));
        Messaging::log('sms', $notifiable, $to, $notification->subject, $result);
    }
}
