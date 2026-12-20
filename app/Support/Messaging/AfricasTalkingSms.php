<?php

namespace App\Support\Messaging;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Africa's Talking bulk SMS: POST /version1/messaging (form), apiKey header. Status code 100-102 = accepted. */
class AfricasTalkingSms
{
    public const LIVE = 'https://api.africastalking.com/version1/messaging';

    public const SANDBOX = 'https://api.sandbox.africastalking.com/version1/messaging';

    public function send(string $to, string $message): MessageResult
    {
        $username = (string) Messaging::setting('at_username');
        $key = Messaging::secret('at_api_key');
        if ($username === '' || ! $key) {
            return MessageResult::failed('Africa\'s Talking is not set up.');
        }
        $sandbox = $username === 'sandbox' || Messaging::setting('at_sandbox') === '1';
        $form = ['username' => $username, 'to' => '+'.ltrim($to, '+'), 'message' => $message];
        if ($from = Messaging::setting('at_sender_id')) {
            $form['from'] = $from;
        }
        try {
            $res = Http::asForm()->acceptJson()->timeout(15)->withHeaders(['apiKey' => $key])
                ->post($sandbox ? self::SANDBOX : self::LIVE, $form);
        } catch (ConnectionException $e) {
            return MessageResult::failed('Could not reach Africa\'s Talking: '.$e->getMessage());
        }
        if (! $res->successful()) {
            return MessageResult::failed('Africa\'s Talking answered '.$res->status().': '.mb_strimwidth(trim($res->body()), 0, 300, '...'));
        }
        $recipient = $res->json('SMSMessageData.Recipients.0');
        if (! is_array($recipient)) {
            return MessageResult::failed((string) ($res->json('SMSMessageData.Message') ?: 'No recipient accepted the message.'));
        }
        $code = (int) ($recipient['statusCode'] ?? 0);

        return in_array($code, [100, 101, 102], true)
            ? new MessageResult(true, $recipient['messageId'] ?? null, null, $recipient['cost'] ?? null)
            : MessageResult::failed((string) ($recipient['status'] ?? 'Rejected').' (code '.$code.')');
    }
}
