<?php

namespace App\Support\Messaging;

use App\Models\AppSetting;
use App\Models\MessageLog;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Admin-configured SMS (Africa's Talking) and WhatsApp (Meta WhatsApp Cloud API) alerts.
 * Secrets are stored encrypted with the app key and never shown again once saved.
 */
class Messaging
{
    public const SCOPES = [
        'action' => 'Only when something is waiting for the person (approvals, items to issue, overdue returns) and bad news',
        'all' => 'Every alert, including progress updates',
    ];

    public static function setting(string $key, ?string $default = null): ?string
    {
        return AppSetting::get('msg_'.$key, $default);
    }

    public static function put(string $key, ?string $value): void
    {
        AppSetting::put('msg_'.$key, $value === '' ? null : $value);
    }

    public static function secret(string $key): ?string
    {
        $v = self::setting($key);
        if (! $v) {
            return null;
        }
        try {
            return Crypt::decryptString($v);
        } catch (DecryptException) {
            return null; // app key changed: the admin must enter it again
        }
    }

    public static function putSecret(string $key, ?string $value): void
    {
        self::put($key, $value ? Crypt::encryptString($value) : null);
    }

    public static function smsReady(): bool
    {
        return self::setting('sms_enabled') === '1' && self::setting('at_username') && self::secret('at_api_key');
    }

    public static function whatsappReady(): bool
    {
        return self::setting('wa_enabled') === '1' && self::setting('wa_phone_number_id') && self::secret('wa_token') && self::setting('wa_template');
    }

    /** Whether an alert of this kind (info = waiting / ok = progress / bad = problem) goes out by SMS / WhatsApp. */
    public static function allowsKind(string $kind): bool
    {
        return self::setting('scope', 'action') === 'all' || $kind !== 'ok';
    }

    /**
     * A phone number in international form without "+" (2567XXXXXXXX), or null when it cannot be one.
     * Local numbers starting with 0 get the configured country code (Uganda, 256, by default).
     */
    public static function normalise(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if ($digits === '') {
            return null;
        }
        if (str_starts_with(trim((string) $phone), '+')) {
            // already international
        } elseif (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = self::setting('country_code', '256').substr($digits, 1);
        }

        return strlen($digits) >= 9 && strlen($digits) <= 15 ? $digits : null;
    }

    /** One message line: "Subject: body Link" trimmed to fit 2 SMS segments. */
    public static function smsText(string $subject, string $body, string $url): string
    {
        $company = AppSetting::get('company_name', config('app.name'));
        $text = "{$company}: {$subject}. ".mb_strimwidth($body, 0, 200, '...');

        return mb_strimwidth($text, 0, 300 - mb_strlen($url) - 1, '...').' '.$url;
    }

    public static function log(string $channel, ?User $user, string $to, ?string $subject, MessageResult $r): void
    {
        MessageLog::create([
            'channel' => $channel, 'user_id' => $user?->id, 'to' => $to, 'subject' => $subject ? mb_substr($subject, 0, 255) : null,
            'status' => $r->ok ? 'sent' : 'failed', 'provider_id' => $r->providerId ? mb_substr($r->providerId, 0, 191) : null,
            'cost' => $r->cost, 'error' => $r->error ? mb_substr($r->error, 0, 2000) : null,
        ]);
    }
}
