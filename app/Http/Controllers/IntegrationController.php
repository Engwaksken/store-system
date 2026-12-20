<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\MessageLog;
use App\Models\User;
use App\Services\Accounting\AccountingSettings;
use App\Support\Messaging\AfricasTalkingSms;
use App\Support\Messaging\Messaging;
use App\Support\Messaging\WhatsAppCloud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Owner/Admin: connections to outside services (SMS, WhatsApp, accounting). Secrets are encrypted and never shown again. */
class IntegrationController extends Controller
{
    public function index()
    {
        Gate::authorize('manage-settings');

        return view('integrations.index', [
            'sms' => [
                'enabled' => Messaging::setting('sms_enabled') === '1', 'username' => Messaging::setting('at_username'),
                'has_key' => (bool) Messaging::secret('at_api_key'), 'sender_id' => Messaging::setting('at_sender_id'), 'sandbox' => Messaging::setting('at_sandbox') === '1',
                'ready' => Messaging::smsReady(),
            ],
            'wa' => [
                'enabled' => Messaging::setting('wa_enabled') === '1', 'phone_number_id' => Messaging::setting('wa_phone_number_id'),
                'has_token' => (bool) Messaging::secret('wa_token'), 'template' => Messaging::setting('wa_template'), 'language' => Messaging::setting('wa_language', 'en'),
                'ready' => Messaging::whatsappReady(),
            ],
            'scope' => Messaging::setting('scope', 'action'),
            'countryCode' => Messaging::setting('country_code', '256'),
            'optedIn' => ['sms' => User::where('is_active', true)->where('notify_sms', true)->count(), 'whatsapp' => User::where('is_active', true)->where('notify_whatsapp', true)->count()],
            'log' => MessageLog::with('user')->latest('id')->limit(30)->get(),
            ...(class_exists(AccountingSettings::class) ? AccountingSettings::viewData() : []),
        ]);
    }

    public function updateMessaging(Request $request)
    {
        Gate::authorize('manage-settings');
        $data = $request->validate([
            'sms_enabled' => 'nullable|boolean',
            'at_username' => 'nullable|required_if:sms_enabled,1|string|max:100|regex:/^[A-Za-z0-9_.-]+$/',
            'at_api_key' => 'nullable|string|max:255',
            'at_sender_id' => 'nullable|string|max:11|regex:/^[A-Za-z0-9 ]+$/',
            'at_sandbox' => 'nullable|boolean',
            'wa_enabled' => 'nullable|boolean',
            'wa_phone_number_id' => 'nullable|required_if:wa_enabled,1|string|max:40|regex:/^\d+$/',
            'wa_token' => 'nullable|string|max:1000',
            'wa_template' => 'nullable|required_if:wa_enabled,1|string|max:100|regex:/^[a-z0-9_]+$/',
            'wa_language' => 'nullable|string|max:10|regex:/^[a-z]{2,3}(_[A-Z]{2})?$/',
            'scope' => ['required', Rule::in(array_keys(Messaging::SCOPES))],
            'country_code' => 'required|string|regex:/^\d{1,4}$/',
        ], ['wa_template.regex' => 'Template names use lower-case letters, numbers and underscores, as in Meta Business Manager.']);

        Messaging::put('sms_enabled', $request->boolean('sms_enabled') ? '1' : null);
        Messaging::put('at_username', $data['at_username'] ?? null);
        Messaging::put('at_sender_id', $data['at_sender_id'] ?? null);
        Messaging::put('at_sandbox', $request->boolean('at_sandbox') ? '1' : null);
        Messaging::put('wa_enabled', $request->boolean('wa_enabled') ? '1' : null);
        Messaging::put('wa_phone_number_id', $data['wa_phone_number_id'] ?? null);
        Messaging::put('wa_template', $data['wa_template'] ?? null);
        Messaging::put('wa_language', $data['wa_language'] ?? 'en');
        Messaging::put('scope', $data['scope']);
        Messaging::put('country_code', $data['country_code']);
        // A blank secret field keeps the saved one; "clear" removes it.
        foreach (['at_api_key', 'wa_token'] as $secret) {
            if ($request->boolean('clear_'.$secret)) {
                Messaging::putSecret($secret, null);
            } elseif (filled($data[$secret] ?? null)) {
                Messaging::putSecret($secret, trim($data[$secret]));
            }
        }
        if ($request->boolean('sms_enabled') && ! Messaging::secret('at_api_key')) {
            return back()->withErrors(['at_api_key' => 'Enter the Africa\'s Talking API key.'])->withInput();
        }
        if ($request->boolean('wa_enabled') && ! Messaging::secret('wa_token')) {
            return back()->withErrors(['wa_token' => 'Enter the WhatsApp access token.'])->withInput();
        }
        ActivityLog::record('integrations.messaging', 'SMS / WhatsApp settings changed (SMS '.(Messaging::smsReady() ? 'on' : 'off').', WhatsApp '.(Messaging::whatsappReady() ? 'on' : 'off').')');

        return redirect()->to(route('integrations.index').'#messaging')->with('status', 'Messaging settings saved.');
    }

    /** Sends one test message so the admin sees at once whether the credentials work. */
    public function testMessage(Request $request, AfricasTalkingSms $sms, WhatsAppCloud $whatsapp)
    {
        Gate::authorize('manage-settings');
        $data = $request->validate(['channel' => 'required|in:sms,whatsapp', 'phone' => 'required|string|max:30']);
        $to = Messaging::normalise($data['phone']);
        if (! $to) {
            return back()->withErrors(['phone' => 'That does not look like a phone number.'])->withInput();
        }
        $company = AppSetting::get('company_name', config('app.name'));
        $result = $data['channel'] === 'sms'
            ? $sms->send($to, "{$company}: test message from the store system. SMS alerts work.")
            : $whatsapp->send($to, 'Test message', "{$company}: WhatsApp alerts from the store system work.");
        Messaging::log($data['channel'], $request->user(), $to, 'Test message', $result);

        $back = redirect()->to(route('integrations.index').'#messaging');

        return $result->ok ? $back->with('status', 'Test message sent to +'.$to.'.') : $back->withErrors(['test' => 'The test message failed: '.$result->error]);
    }
}
