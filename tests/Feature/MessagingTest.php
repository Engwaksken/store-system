<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\MessageLog;
use App\Notifications\WorkflowAlert;
use App\Support\Messaging\Messaging;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    private function configure(array $extra = []): void
    {
        $this->actingAs($this->admin)->put(route('integrations.messaging.update'), [
            'sms_enabled' => 1, 'at_username' => 'kemmy', 'at_api_key' => 'atsk_secret', 'at_sender_id' => 'KEMMY',
            'wa_enabled' => 1, 'wa_phone_number_id' => '1234567890', 'wa_token' => 'EAAG-token', 'wa_template' => 'store_alert', 'wa_language' => 'en',
            'scope' => 'action', 'country_code' => '256', ...$extra,
        ])->assertSessionHasNoErrors();
    }

    private function fakeProviders(): void
    {
        Http::fake([
            'api.africastalking.com/*' => Http::response(['SMSMessageData' => ['Message' => 'Sent to 1/1', 'Recipients' => [
                ['statusCode' => 101, 'number' => '+256772123456', 'status' => 'Success', 'cost' => 'UGX 30.0000', 'messageId' => 'ATXid_1'],
            ]]]),
            'graph.facebook.com/*' => Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.ABC']]]),
        ]);
    }

    public function test_admin_configures_and_secrets_are_encrypted_and_never_shown(): void
    {
        $this->configure();
        $this->assertTrue(Messaging::smsReady());
        $this->assertTrue(Messaging::whatsappReady());
        $this->assertSame('atsk_secret', Messaging::secret('at_api_key'));
        $this->assertNotSame('atsk_secret', AppSetting::get('msg_at_api_key')); // stored encrypted

        $page = $this->actingAs($this->admin)->get(route('integrations.index'))->assertOk();
        $page->assertDontSee('atsk_secret')->assertDontSee('EAAG-token')->assertSee('saved; leave empty to keep');

        // Saving again with empty secret fields keeps them.
        $this->configure(['at_api_key' => '', 'wa_token' => '']);
        $this->assertSame('EAAG-token', Messaging::secret('wa_token'));

        $this->actingAs($this->store)->get(route('integrations.index'))->assertForbidden();
        $this->actingAs($this->store)->put(route('integrations.messaging.update'), ['scope' => 'all', 'country_code' => '1'])->assertForbidden();
    }

    public function test_opted_in_user_gets_sms_and_whatsapp_for_work_waiting_but_not_progress(): void
    {
        $this->configure();
        $this->fakeProviders();
        $this->pm->forceFill(['phone' => '0772 123456', 'notify_sms' => true, 'notify_whatsapp' => true])->save();

        $this->pm->notify(new WorkflowAlert('Approval needed: MR-1', 'Brian submitted MR-1.', 'https://store.test/requests/1'));

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'africastalking.com/version1/messaging')
            && $r->header('apiKey')[0] === 'atsk_secret' && $r['to'] === '+256772123456' && $r['from'] === 'KEMMY'
            && str_contains($r['message'], 'Approval needed: MR-1') && str_contains($r['message'], 'https://store.test/requests/1'));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com/v21.0/1234567890/messages')
            && $r->hasHeader('Authorization', 'Bearer EAAG-token') && $r['to'] === '256772123456'
            && $r['template']['name'] === 'store_alert' && $r['template']['components'][0]['parameters'][0]['text'] === 'Approval needed: MR-1');
        $this->assertSame(2, MessageLog::where('status', 'sent')->count());
        $this->assertSame('UGX 30.0000', MessageLog::where('channel', 'sms')->value('cost'));

        // A progress update ("ok") is not sent by SMS in the default scope.
        Http::fake();
        $this->pm->notify(new WorkflowAlert('Approved', 'Good news.', 'https://store.test', 'Open', 'ok'));
        Http::assertNothingSent();
    }

    public function test_not_opted_in_or_no_phone_means_no_message(): void
    {
        $this->configure();
        $this->fakeProviders();
        $this->staff->forceFill(['phone' => '0772 123456'])->save(); // not opted in
        $this->staff->notify(new WorkflowAlert('Approval needed', 'x', 'https://store.test'));
        Http::assertNothingSent();

        // Opting in needs a valid number.
        $this->actingAs($this->staff)->put(route('notifications.settings.update'), ['notify_email' => 1, 'notify_push' => 1, 'notify_sms' => 1, 'phone' => '12'])
            ->assertSessionHasErrors('phone');
        $this->actingAs($this->staff)->put(route('notifications.settings.update'), ['notify_email' => 1, 'notify_push' => 1, 'notify_sms' => 1, 'notify_whatsapp' => 0, 'phone' => '+256 700 111 222'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($this->staff->fresh()->notify_sms);
        $this->actingAs($this->staff)->get(route('notifications.settings'))->assertSee('notify_sms', false);
    }

    public function test_provider_failure_is_logged_and_never_breaks_the_workflow(): void
    {
        $this->configure(['wa_enabled' => 0]);
        Http::fake(['api.africastalking.com/*' => Http::response(['SMSMessageData' => ['Message' => 'InsufficientBalance', 'Recipients' => [
            ['statusCode' => 405, 'number' => '+256772123456', 'status' => 'InsufficientBalance', 'cost' => '0', 'messageId' => 'None'],
        ]]])]);
        $this->pm->forceFill(['phone' => '0772123456', 'notify_sms' => true])->save();

        $req = $this->submittedRequest(); // notifies the PM through the normal workflow
        $this->assertNotNull($req->id);
        $log = MessageLog::sole();
        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('InsufficientBalance', $log->error);
    }

    public function test_test_message_button(): void
    {
        $this->configure();
        $this->fakeProviders();
        $this->actingAs($this->admin)->post(route('integrations.messaging.test'), ['channel' => 'sms', 'phone' => '0772123456'])
            ->assertSessionHas('status', 'Test message sent to +256772123456.');
        $this->actingAs($this->admin)->post(route('integrations.messaging.test'), ['channel' => 'whatsapp', 'phone' => 'abc'])->assertSessionHasErrors('phone');
        $this->actingAs($this->admin)->get(route('integrations.index'))->assertSee('Test message')->assertSee('+256772123456');
    }

    public function test_phone_normalisation(): void
    {
        $this->assertSame('256772123456', Messaging::normalise('0772 123 456'));
        $this->assertSame('254712345678', Messaging::normalise('+254 712 345678'));
        $this->assertSame('256772123456', Messaging::normalise('00256772123456'));
        $this->assertNull(Messaging::normalise('12'));
        $this->assertNull(Messaging::normalise(null));
    }
}
