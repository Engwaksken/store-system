<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Two-step sign-in with an authenticator app. Each user may turn it on; the Owner/Admin chooses which roles must use it
 * (Settings → Security). Passkey sign-in already proves the device and the fingerprint / face, so it skips the code.
 */
final class TwoFactor
{
    public const SETTING = 'two_factor_roles';

    /** Roles the go-live check expects to be covered: the people who approve or pay money. */
    public const RECOMMENDED = [Role::Admin, Role::OverallManager, Role::Accountant];

    /** @return list<string> role values that must use two-step sign-in */
    public static function requiredRoles(): array
    {
        $raw = (string) rescue(fn () => AppSetting::get(self::SETTING), '', false);

        return array_values(array_filter(explode(',', $raw), fn ($r) => Role::tryFrom($r) !== null));
    }

    public static function requiredFor(User $user): bool
    {
        return in_array($user->role->value, self::requiredRoles(), true);
    }

    /** Signed in but still has to set it up before doing anything else. */
    public static function setupPending(User $user): bool
    {
        return self::requiredFor($user) && ! $user->hasTwoFactor();
    }

    /** @return list<string> eight one-time recovery codes like "k3x9-m2qp" */
    public static function newRecoveryCodes(): array
    {
        return array_map(fn () => Str::lower(Str::random(4).'-'.Str::random(4)), range(1, 8));
    }

    /**
     * Checks an authenticator code or an unused recovery code. A recovery code is used up; an app code cannot be
     * replayed (the last accepted time step is stored). Returns 'app', 'recovery' or null.
     */
    public static function attempt(User $user, string $input): ?string
    {
        if (! $user->hasTwoFactor()) {
            return null;
        }
        $input = trim($input);
        $step = Totp::verify($user->two_factor_secret, $input, $user->two_factor_last_step);
        if ($step !== null) {
            $user->forceFill(['two_factor_last_step' => $step])->save();

            return 'app';
        }
        $codes = $user->two_factor_recovery_codes ?? [];
        $normal = Str::lower(preg_replace('/\s/', '', $input) ?? '');
        foreach ($codes as $i => $code) {
            if (hash_equals($code, $normal)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return 'recovery';
            }
        }

        return null;
    }

    public static function issuer(): string
    {
        return (string) (rescue(fn () => AppSetting::get('company_name'), null, false) ?: config('app.name'));
    }
}
