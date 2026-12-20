<?php

namespace App\Support\Messaging;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Meta WhatsApp Cloud API. Messages the business starts must use an approved template; the template set in
 * Integrations takes two body variables: {{1}} the alert title and {{2}} the details with the link.
 */
class WhatsAppCloud
{
    public const API = 'https://graph.facebook.com/v21.0';

    public function send(string $to, string $title, string $details): MessageResult
    {
        $phoneId = (string) Messaging::setting('wa_phone_number_id');
        $token = Messaging::secret('wa_token');
        $template = (string) Messaging::setting('wa_template');
        if ($phoneId === '' || ! $token || $template === '') {
            return MessageResult::failed('WhatsApp is not set up.');
        }
        // Template variables may not contain new lines, tabs or more than 4 spaces in a row.
        $clean = fn (string $s, int $max) => mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', $s)), 0, $max, '...');
        $payload = [
            'messaging_product' => 'whatsapp', 'to' => ltrim($to, '+'), 'type' => 'template',
            'template' => [
                'name' => $template, 'language' => ['code' => Messaging::setting('wa_language', 'en') ?: 'en'],
                'components' => [['type' => 'body', 'parameters' => [
                    ['type' => 'text', 'text' => $clean($title, 120)],
                    ['type' => 'text', 'text' => $clean($details, 900)],
                ]]],
            ],
        ];
        try {
            $res = Http::withToken($token)->acceptJson()->timeout(15)->post(self::API.'/'.rawurlencode($phoneId).'/messages', $payload);
        } catch (ConnectionException $e) {
            return MessageResult::failed('Could not reach WhatsApp: '.$e->getMessage());
        }
        if (! $res->successful()) {
            return MessageResult::failed('WhatsApp answered '.$res->status().': '.($res->json('error.message') ?: mb_strimwidth(trim($res->body()), 0, 300, '...')));
        }

        return new MessageResult(true, $res->json('messages.0.id'));
    }
}
