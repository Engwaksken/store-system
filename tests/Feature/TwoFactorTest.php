<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Support\Totp;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    private function enable($user): string
    {
        $secret = Totp::generateSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['aaaa-bbbb', 'cccc-dddd']])->save();

        return $secret;
    }

    public function test_totp_matches_rfc_6238_reference_values(): void
    {
        // RFC 6238 appendix B, SHA-1 secret "12345678901234567890" (last 6 digits of the 8-digit values).
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('287082', Totp::at($secret, intdiv(59, 30)));
        $this->assertSame('081804', Totp::at($secret, intdiv(1111111109, 30)));
        $this->assertSame('005924', Totp::at($secret, intdiv(1234567890, 30)));
        $this->assertSame('12345678901234567890', Totp::base32Decode($secret));
    }

    public function test_a_code_cannot_be_replayed(): void
    {
        $secret = Totp::generateSecret();
        $step = Totp::currentStep();
        $code = Totp::at($secret, $step);
        $this->assertSame($step, Totp::verify($secret, $code));
        $this->assertNull(Totp::verify($secret, $code, $step));
    }

    public function test_login_with_two_factor_needs_the_code(): void
    {
        $secret = $this->enable($this->accountant);

        $this->post('/login', ['email' => $this->accountant->email, 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get('/')->assertRedirect(route('login'));

        $this->post(route('two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.verify'), ['code' => Totp::at($secret, Totp::currentStep())])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->accountant);
    }

    public function test_recovery_code_works_once(): void
    {
        $this->enable($this->accountant);
        $this->post('/login', ['email' => $this->accountant->email, 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['code' => 'AAAA-BBBB'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->accountant);
        $this->assertSame(['cccc-dddd'], $this->accountant->fresh()->two_factor_recovery_codes);

        $this->post('/logout');
        $this->post('/login', ['email' => $this->accountant->email, 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['code' => 'aaaa-bbbb'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_challenge_without_password_step_goes_back_to_login(): void
    {
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
        $this->post(route('two-factor.verify'), ['code' => '123456'])->assertRedirect(route('login'));
    }

    public function test_user_sets_up_and_confirms_with_the_app(): void
    {
        $this->actingAs($this->staff)->post(route('two-factor.start'), ['current_password' => 'password'])->assertRedirect();
        $secret = session('two_factor.setup_secret');
        $this->assertNotEmpty($secret);
        $this->get(route('password.change'))->assertOk()->assertSee('<svg', false)->assertSee(substr($secret, 0, 4));

        $this->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($this->staff->fresh()->hasTwoFactor());

        $this->post(route('two-factor.confirm'), ['code' => Totp::at($secret, Totp::currentStep())])->assertSessionHas('recoveryCodes');
        $fresh = $this->staff->fresh();
        $this->assertTrue($fresh->hasTwoFactor());
        $this->assertCount(8, $fresh->two_factor_recovery_codes);
        // Stored encrypted, never in plain text.
        $raw = \DB::table('users')->where('id', $this->staff->id)->value('two_factor_secret');
        $this->assertNotSame($secret, $raw);
    }

    public function test_admin_chooses_required_roles_and_they_must_set_it_up(): void
    {
        $this->actingAs($this->admin)->put(route('settings.update'), [
            'company_name' => 'Co', 'two_factor_roles_sent' => 1, 'two_factor_roles' => ['accountant'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['accountant'], TwoFactor::requiredRoles());

        $this->actingAs($this->accountant)->get('/')->assertRedirect(route('password.change').'#two-factor');
        $this->actingAs($this->accountant)->get(route('password.change'))->assertOk()->assertSee('Your role must use two-step sign-in');
        // Other roles are unaffected.
        $this->actingAs($this->staff)->get('/')->assertOk();

        // Mobile app: blocked with a clear code until set up.
        Auth::forgetGuards();
        $token = $this->accountant->createToken('phone')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/dashboard')->assertStatus(403)->assertJsonPath('code', 'two_factor_setup_required');

        // A required role cannot turn it off.
        $secret = $this->enable($this->accountant);
        $this->actingAs($this->accountant)->delete(route('two-factor.disable'), ['current_password' => 'password', 'code' => Totp::at($secret, Totp::currentStep())])
            ->assertSessionHasErrors('code');
        $this->assertTrue($this->accountant->fresh()->hasTwoFactor());

        // Unticking every role clears the requirement.
        $this->actingAs($this->admin)->put(route('settings.update'), ['company_name' => 'Co', 'two_factor_roles_sent' => 1]);
        $this->assertSame([], TwoFactor::requiredRoles());
    }

    public function test_user_turns_it_off_with_a_code(): void
    {
        $secret = $this->enable($this->staff);
        $this->actingAs($this->staff)->delete(route('two-factor.disable'), ['current_password' => 'password', 'code' => Totp::at($secret, Totp::currentStep())])
            ->assertSessionHasNoErrors();
        $this->assertFalse($this->staff->fresh()->hasTwoFactor());
    }

    public function test_admin_resets_a_lost_phone_and_signs_out_the_mobile_app(): void
    {
        $this->enable($this->staff);
        $this->staff->createToken('phone');
        $this->actingAs($this->pm)->delete(route('users.two-factor.reset', $this->staff))->assertForbidden();
        $this->actingAs($this->admin)->delete(route('users.two-factor.reset', $this->staff))->assertSessionHasNoErrors();
        $this->assertFalse($this->staff->fresh()->hasTwoFactor());
        $this->assertSame(0, $this->staff->tokens()->count());
    }

    public function test_mobile_login_asks_for_the_code(): void
    {
        $secret = $this->enable($this->accountant);
        $body = ['email' => $this->accountant->email, 'password' => 'password', 'device_name' => 'Phone'];

        $this->postJson('/api/v1/auth/login', $body)->assertStatus(401)->assertJsonPath('code', 'two_factor_required');
        $this->postJson('/api/v1/auth/login', [...$body, 'code' => '000000'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/auth/login', [...$body, 'code' => Totp::at($secret, Totp::currentStep())])
            ->assertOk()->assertJsonStructure(['token'])->assertJsonPath('user.two_factor_enabled', true);
    }

    public function test_go_live_check_warns_until_money_roles_are_covered(): void
    {
        $this->artisan('cms:go-live-check')->expectsOutputToContain('Two-step sign-in required');
        AppSetting::put(TwoFactor::SETTING, 'admin,overall_manager,accountant');
        $this->assertSame([], array_diff(['admin', 'overall_manager', 'accountant'], TwoFactor::requiredRoles()));
    }
}
