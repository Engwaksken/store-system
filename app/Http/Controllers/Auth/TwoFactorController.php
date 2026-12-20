<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Qr;
use App\Support\Totp;
use App\Support\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Two-step sign-in with an authenticator app: the code step after the password, setup and confirmation,
 * recovery codes, turning it off, and the Owner/Admin resetting it for someone who lost their phone.
 */
class TwoFactorController extends Controller
{
    // ------------------------------------------------------------------ sign-in step (guest)

    public function challenge(Request $request)
    {
        if (! $this->pendingUser($request)) {
            return redirect()->route('login')->withErrors(['email' => 'Sign in again.']);
        }

        return view('auth.two-factor-challenge');
    }

    public function verify(Request $request)
    {
        $request->validate(['code' => 'required|string|max:20']);
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'That took too long. Sign in again.']);
        }
        $key = 'two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }
        $how = TwoFactor::attempt($user, $request->input('code'));
        if (! $how) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['code' => 'That code is not right. Use the current 6-digit code from your authenticator app, or a recovery code.']);
        }
        RateLimiter::clear($key);
        $remember = (bool) $request->session()->pull('two_factor.login.remember', false);
        $request->session()->forget('two_factor.login');
        Auth::login($user, $remember);
        $request->session()->regenerate();
        ActivityLog::record('auth.login', $user->name.' logged in (two-step'.($how === 'recovery' ? ', recovery code' : '').')', $user);
        $left = count($user->two_factor_recovery_codes ?? []);

        return redirect()->intended(route('dashboard'))->with('status', $how === 'recovery'
            ? "Signed in with a recovery code. {$left} recovery code(s) left; make new ones under Sign-in & security."
            : null);
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('two_factor.login');
        if (! $pending || ($pending['expires'] ?? 0) < now()->timestamp) {
            return null;
        }
        $user = User::where('is_active', true)->find($pending['id']);

        return $user && $user->hasTwoFactor() ? $user : null;
    }

    // ------------------------------------------------------------------ the user's own settings

    /** Starts setup: a new secret kept in the session until the user proves the app shows the right code. */
    public function start(Request $request)
    {
        $request->validate(['current_password' => 'required|current_password']);
        $user = $request->user();
        if ($user->hasTwoFactor()) {
            return redirect()->to(route('password.change').'#two-factor')->with('status', 'Two-step sign-in is already on.');
        }
        $request->session()->put('two_factor.setup_secret', Totp::generateSecret());

        return redirect()->to(route('password.change').'#two-factor');
    }

    public function confirm(Request $request)
    {
        $request->validate(['code' => 'required|string|max:10']);
        $user = $request->user();
        $secret = $request->session()->get('two_factor.setup_secret');
        if (! $secret) {
            return redirect()->to(route('password.change').'#two-factor')->withErrors(['code' => 'Start the setup again.']);
        }
        $step = Totp::verify($secret, $request->input('code'));
        if ($step === null) {
            return redirect()->to(route('password.change').'#two-factor')->withErrors(['code' => 'That code is not right. Check the time on your phone is set automatically and try the newest code.']);
        }
        $codes = TwoFactor::newRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $codes, 'two_factor_last_step' => $step,
        ])->save();
        $request->session()->forget('two_factor.setup_secret');
        ActivityLog::record('auth.two_factor_on', $user->name.' turned on two-step sign-in', $user);

        return redirect()->to(route('password.change').'#two-factor')
            ->with('status', 'Two-step sign-in is on.')->with('recoveryCodes', $codes);
    }

    public function recoveryCodes(Request $request)
    {
        $request->validate(['current_password' => 'required|current_password']);
        $user = $request->user();
        abort_unless($user->hasTwoFactor(), 404);
        $codes = TwoFactor::newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();
        ActivityLog::record('auth.two_factor_codes', $user->name.' made new two-step recovery codes', $user);

        return redirect()->to(route('password.change').'#two-factor')
            ->with('status', 'New recovery codes made. The old ones no longer work.')->with('recoveryCodes', $codes);
    }

    public function disable(Request $request)
    {
        $request->validate(['current_password' => 'required|current_password', 'code' => 'required|string|max:20']);
        $user = $request->user();
        if (TwoFactor::requiredFor($user)) {
            return redirect()->to(route('password.change').'#two-factor')->withErrors(['code' => 'Your role must use two-step sign-in, so it cannot be turned off. Ask the Owner/Admin to reset it if you changed phones.']);
        }
        if (! TwoFactor::attempt($user, $request->input('code'))) {
            return redirect()->to(route('password.change').'#two-factor')->withErrors(['code' => 'That code is not right.']);
        }
        $this->clear($user);
        ActivityLog::record('auth.two_factor_off', $user->name.' turned off two-step sign-in', $user);

        return redirect()->to(route('password.change').'#two-factor')->with('status', 'Two-step sign-in is off.');
    }

    /** Owner/Admin: a user lost their phone. They set it up again at their next sign-in (if their role requires it). */
    public function reset(Request $request, User $user)
    {
        Gate::authorize('manage-users');
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['two_factor' => 'Use Sign-in & security to change your own two-step sign-in.']);
        }
        $this->clear($user);
        $user->tokens()->delete();
        ActivityLog::record('auth.two_factor_reset', $request->user()->name." reset two-step sign-in for {$user->name}", $user);

        return back()->with('status', "Two-step sign-in reset for {$user->name}. They were signed out of the mobile app.");
    }

    private function clear(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
    }

    /** Data for the Sign-in & security tab. */
    public static function viewData(Request $request): array
    {
        $user = $request->user();
        $secret = $user->hasTwoFactor() ? null : $request->session()->get('two_factor.setup_secret');

        return [
            'twoFactorOn' => $user->hasTwoFactor(),
            'twoFactorRequired' => TwoFactor::requiredFor($user),
            'twoFactorSecret' => $secret,
            'twoFactorQr' => $secret ? Qr::svg(Totp::uri($secret, $user->email, TwoFactor::issuer())) : null,
            'recoveryLeft' => count($user->two_factor_recovery_codes ?? []),
        ];
    }
}
