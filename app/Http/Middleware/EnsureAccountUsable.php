<?php

namespace App\Http\Middleware;

use App\Support\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Logs out deactivated users immediately, forces a password change after an admin reset, and two-step sign-in setup where required. */
class EnsureAccountUsable
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'Your account is deactivated.']);
        }
        if ($user && $user->must_change_password && ! $request->routeIs('password.change*', 'logout')) {
            return redirect()->route('password.change')->with('status', 'Please set a new password to continue.');
        }

        // Roles the Owner/Admin marked as "must use two-step sign-in" set it up before anything else.
        if ($user && TwoFactor::setupPending($user) && ! $request->routeIs('two-factor.*', 'password.change*', 'logout')) {
            return redirect()->to(route('password.change').'#two-factor')->with('status', 'Your role must use two-step sign-in. Set it up with an authenticator app to continue.');
        }

        return $next($request);
    }
}
