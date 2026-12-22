<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasFactory;

    public const STATUSES = ['planned', 'active', 'on_hold', 'completed', 'cancelled'];

    protected $fillable = ['code', 'name', 'client', 'location', 'start_date', 'end_date', 'status', 'budget', 'manager_id', 'description', 'created_by'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'budget' => 'decimal:2', 'manager_id' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function requests(): HasMany
    {
        return $this->hasMany(MaterialRequest::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(MaterialIssue::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * Projects a user may see (row-level scoping).
     * - Company-wide roles (Admin, Overall Manager, Accountant, Procurement, Auditor): every project.
     * - Storekeeper: projects ticked on their user record, plus the project of any site store they are assigned to.
     * - Project Manager / Staff: projects they manage or are a member of.
     */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->hasRole(Role::Admin, Role::OverallManager, Role::Accountant, Role::Procurement, Role::Auditor)) {
            return $q;
        }

        return $q->where(function ($w) use ($user) {
            $w->where('manager_id', $user->id)->orWhereHas('members', fn ($m) => $m->whereKey($user->id));
            if ($user->role === Role::Storekeeper) {
                $w->orWhereIn('id', Store::operableBy($user)->whereNotNull('project_id')->select('project_id'));
            }
        });
    }

    public function statusLabel(): string
    {
        return ucfirst(str_replace('_', ' ', $this->status));
    }

    /** Badge colour, see .badge in public/css/app.css. */
    public function tone(): string
    {
        return match ($this->status) {
            'active' => 'approved', 'on_hold' => 'pending', 'completed' => 'partial', default => 'muted',
        };
    }

    /** Projects the user may raise material requests against. */
    public function scopeRequestableBy(Builder $q, User $user): Builder
    {
        $q->whereIn('status', ['planned', 'active']);
        if ($user->isAdmin()) {
            return $q;
        }
        if (! $user->hasRole(Role::Staff, Role::ProjectManager)) {
            return $q->whereRaw('1 = 0');
        }

        return $q->where(fn ($w) => $w->where('manager_id', $user->id)
            ->orWhereHas('members', fn ($m) => $m->whereKey($user->id)));
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(ProjectBudget::class);
    }

    public function boqItems(): HasMany
    {
        return $this->hasMany(BoqItem::class)->orderBy('ref');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class)->orderBy('sort')->orderBy('planned_on');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(ExpenseClaim::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }
}
