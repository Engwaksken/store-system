<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Role $role
 * @property int|null $custom_role_id
 * @property string|null $phone
 * @property string|null $avatar_path
 * @property bool $is_active
 * @property bool $must_change_password
 * @property bool $notify_email
 * @property bool $notify_push
 * @property bool $notify_sms
 * @property bool $notify_whatsapp
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'custom_role_id', 'phone', 'avatar_path', 'is_active', 'must_change_password', 'notify_email', 'notify_push', 'notify_sms', 'notify_whatsapp'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected $attributes = ['role' => 'staff', 'is_active' => true, 'must_change_password' => false, 'notify_email' => true, 'notify_push' => true, 'notify_sms' => false, 'notify_whatsapp' => false];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'notify_email' => 'boolean',
            'notify_push' => 'boolean',
            'notify_sms' => 'boolean',
            'notify_whatsapp' => 'boolean',
            'must_change_password' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** Two-step sign-in with an authenticator app is set up and confirmed. */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && ! empty($this->two_factor_secret);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /** Projects the user is assigned to as staff. */
    public function assignedProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->withTimestamps();
    }

    /** Stores this user (storekeeper) is assigned to. */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class)->withTimestamps();
    }

    /** WebAuthn passkeys for fingerprint / face sign-in on the web. */
    public function passkeys(): HasMany
    {
        return $this->hasMany(Passkey::class);
    }

    /** Phones with fingerprint / face sign-in turned on in the mobile app. */
    public function deviceSignInKeys(): HasMany
    {
        return $this->hasMany(DeviceSignInKey::class);
    }

    public function managedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'manager_id');
    }

    public function customRole(): BelongsTo
    {
        return $this->belongsTo(CustomRole::class);
    }

    public function roleLabel(): string
    {
        return $this->customRole?->name ?? $this->role->label();
    }

    /** True when the user is the project's manager or an assigned member. */
    public function isAssignedTo(Project $project): bool
    {
        return $project->manager_id === $this->id
            || $project->members()->whereKey($this->id)->exists();
    }

    /** Projects this user is a team member of (project_user). Managing a project is projects.manager_id. */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->withTimestamps();
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }
}
