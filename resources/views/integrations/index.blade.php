@extends('layouts.app')
@section('title', 'Integrations')
@section('content')
<div class="page-head"><div><h1>Integrations</h1><p>Connect the store system to SMS, WhatsApp and your accounting package. Keys and tokens are stored encrypted and are never shown again after saving.</p></div></div>

<x-tabs id="integrations">
    <x-tab title="SMS & WhatsApp" icon="fa-comment-sms" name="messaging">
        <x-stats :cards="[
            ['SMS', $sms['ready'] ? 'On' : 'Off', 'fa-comment-sms', $sms['ready'] ? '' : 'gold', '#sms-settings'],
            ['WhatsApp', $wa['ready'] ? 'On' : 'Off', 'fa-comments', $wa['ready'] ? '' : 'gold', '#whatsapp-settings'],
            ['People opted in to SMS', $optedIn['sms'], 'fa-user-check', 'navy', Gate::allows('manage-users') ? route('users.index', ['alerts' => 'sms']) : null],
            ['People opted in to WhatsApp', $optedIn['whatsapp'], 'fa-user-check', 'navy', Gate::allows('manage-users') ? route('users.index', ['alerts' => 'whatsapp']) : null],
        ]" />
        <form method="POST" action="{{ route('integrations.messaging.update') }}" class="settings-pane" autocomplete="off">
            @csrf @method('PUT')
            <fieldset id="sms-settings"><legend>SMS through Africa's Talking</legend>
                <label class="check"><input type="hidden" name="sms_enabled" value="0"><input type="checkbox" name="sms_enabled" value="1" @checked(old('sms_enabled', $sms['enabled']))> Send SMS alerts</label>
                <div class="form-grid">
                    <div class="field"><label for="at_username">Username</label><input id="at_username" name="at_username" value="{{ old('at_username', $sms['username']) }}" maxlength="100" placeholder="your app username, or sandbox"></div>
                    <div class="field"><label for="at_api_key">API key @if($sms['has_key'])<span class="muted">(saved; leave empty to keep)</span>@endif</label><input id="at_api_key" type="password" name="at_api_key" maxlength="255" autocomplete="new-password" placeholder="{{ $sms['has_key'] ? '••••••••' : 'From Settings > API Key in your Africa\'s Talking account' }}">
                        @if($sms['has_key'])<label class="check"><input type="checkbox" name="clear_at_api_key" value="1"> Remove the saved key</label>@endif</div>
                    <div class="field"><label for="at_sender_id">Sender ID <span class="muted">(optional)</span></label><input id="at_sender_id" name="at_sender_id" value="{{ old('at_sender_id', $sms['sender_id']) }}" maxlength="11" placeholder="Approved short code or alphanumeric ID"></div>
                    <div class="field check-cell"><label class="check"><input type="hidden" name="at_sandbox" value="0"><input type="checkbox" name="at_sandbox" value="1" @checked(old('at_sandbox', $sms['sandbox']))> Sandbox (test without sending real SMS)</label></div>
                </div>
            </fieldset>
            <fieldset id="whatsapp-settings"><legend>WhatsApp through the WhatsApp Cloud API (Meta)</legend>
                <label class="check"><input type="hidden" name="wa_enabled" value="0"><input type="checkbox" name="wa_enabled" value="1" @checked(old('wa_enabled', $wa['enabled']))> Send WhatsApp alerts</label>
                <div class="form-grid">
                    <div class="field"><label for="wa_phone_number_id">Phone number ID</label><input id="wa_phone_number_id" name="wa_phone_number_id" value="{{ old('wa_phone_number_id', $wa['phone_number_id']) }}" maxlength="40" inputmode="numeric" placeholder="WhatsApp Manager > API setup"></div>
                    <div class="field"><label for="wa_token">Access token @if($wa['has_token'])<span class="muted">(saved; leave empty to keep)</span>@endif</label><input id="wa_token" type="password" name="wa_token" maxlength="1000" autocomplete="new-password" placeholder="{{ $wa['has_token'] ? '••••••••' : 'A permanent system-user token' }}">
                        @if($wa['has_token'])<label class="check"><input type="checkbox" name="clear_wa_token" value="1"> Remove the saved token</label>@endif</div>
                    <div class="field"><label for="wa_template">Message template</label><input id="wa_template" name="wa_template" value="{{ old('wa_template', $wa['template']) }}" maxlength="100" placeholder="e.g. store_alert"></div>
                    <div class="field"><label for="wa_language">Template language</label><input id="wa_language" name="wa_language" value="{{ old('wa_language', $wa['language']) }}" maxlength="10" placeholder="en"></div>
                </div>
                <p class="hint">WhatsApp only lets businesses start a conversation with an approved template. Create a <em>Utility</em> template in WhatsApp Manager whose body has two variables, for example: <code>@{{1}}</code> on the first line and <code>@{{2}}</code> below it. The alert title goes in the first, the details and the link in the second.</p>
            </fieldset>
            <fieldset><legend>Who gets messages, and when</legend>
                @foreach(\App\Support\Messaging\Messaging::SCOPES as $k => $label)
                    <label class="check"><input type="radio" name="scope" value="{{ $k }}" @checked(old('scope', $scope) === $k)> {{ $label }}</label>
                @endforeach
                <div class="field" style="max-width:260px"><label for="country_code">Country code for local numbers</label><input id="country_code" name="country_code" value="{{ old('country_code', $countryCode) }}" maxlength="4" inputmode="numeric"></div>
                <p class="hint">Each message costs money, so only people who turn SMS or WhatsApp on under <em>Notification settings</em> and have a phone number on their profile receive them. Numbers like 0772 123456 are sent as +{{ $countryCode }} 772 123456.</p>
            </fieldset>
            <button class="btn"><i class="fas fa-floppy-disk"></i> Save</button>
        </form>

        <form method="POST" action="{{ route('integrations.messaging.test') }}" class="form-grid inline-test">
            @csrf
            <div class="field"><label for="test_channel">Send a test by</label><select id="test_channel" name="channel"><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option></select></div>
            <div class="field"><label for="test_phone">To phone number</label><input id="test_phone" type="tel" name="phone" value="{{ old('phone', auth()->user()->phone) }}" maxlength="30" required></div>
            <div class="field"><button class="btn secondary"><i class="fas fa-paper-plane"></i> Send test</button></div>
        </form>

        <h2 style="margin-top:1.5rem">Recent messages</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>When</th><th>Channel</th><th>To</th><th>Person</th><th>Subject</th><th>Result</th><th class="num">Cost</th></tr></thead>
            <tbody>@forelse($log as $m)
                <tr><td class="nowrap">{{ local_time($m->created_at, 'd M H:i') }}</td><td>{{ $m->channel === 'sms' ? 'SMS' : 'WhatsApp' }}</td><td>+{{ $m->to }}</td><td>{{ $m->user?->name }}</td><td>{{ $m->subject }}</td>
                    <td>@if($m->status === 'sent')<span class="badge approved">Sent</span>@else<span class="badge rejected" title="{{ $m->error }}">Failed</span> <span class="muted">{{ \Illuminate\Support\Str::limit($m->error, 80) }}</span>@endif</td><td class="num">{{ $m->cost }}</td></tr>
            @empty <tr><td colspan="7" class="empty">No messages sent yet.</td></tr> @endforelse</tbody>
        </table></div>
    </x-tab>
    @includeIf('integrations.accounting')
</x-tabs>
@endsection
