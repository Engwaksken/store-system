<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A tool or piece of equipment tracked one by one (see EquipmentService for every status change).
 *
 * @property int $id
 * @property string $asset_no
 * @property string $name
 * @property string|null $category
 * @property string|null $serial_no
 * @property string|null $barcode
 * @property Carbon|null $purchased_on
 * @property string|null $purchase_cost
 * @property string $status
 * @property string $condition
 * @property int $home_store_id
 * @property int|null $project_id
 * @property int|null $holder_id
 * @property string|null $holder_name
 * @property Carbon|null $checked_out_at
 * @property Carbon|null $due_on
 * @property string|null $notes
 * @property int $created_by
 * @property-read Store $homeStore
 * @property-read Project|null $project
 * @property-read User|null $holder
 */
class Equipment extends Model
{
    protected $table = 'equipment';

    protected $fillable = ['asset_no', 'name', 'category', 'serial_no', 'barcode', 'purchased_on', 'purchase_cost', 'condition', 'home_store_id', 'notes', 'created_by'];

    public const STATUSES = [
        'available' => 'Available', 'checked_out' => 'Checked out', 'maintenance' => 'In maintenance', 'lost' => 'Lost', 'retired' => 'Retired',
    ];

    public const CONDITIONS = ['good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor', 'damaged' => 'Damaged'];

    protected function casts(): array
    {
        return ['purchased_on' => 'date', 'purchase_cost' => 'decimal:2', 'checked_out_at' => 'datetime', 'due_on' => 'date'];
    }

    /** @return BelongsTo<Store, $this> */
    public function homeStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'home_store_id');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    /** @return HasMany<EquipmentMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(EquipmentMovement::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function tone(): string
    {
        return match ($this->status) {
            'available' => 'approved', 'checked_out' => $this->isOverdue() ? 'rejected' : 'pending',
            'maintenance' => 'pending', default => 'muted',
        };
    }

    public function isOverdue(): bool
    {
        return $this->status === 'checked_out' && $this->due_on !== null && $this->due_on->lt(today());
    }

    /** Who has it now: the user, or the free-text name (subcontractor, driver...). */
    public function holderLabel(): ?string
    {
        return $this->holder_id !== null ? $this->holder->name : $this->holder_name;
    }

    public function labelCode(): string
    {
        return $this->barcode ?: $this->asset_no;
    }

    /**
     * What a user may see: storekeepers, managers, accountants and auditors see everything; a PM sees equipment
     * out on their projects; anyone sees what they hold themselves.
     *
     * @param  Builder<Equipment>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasRole(Role::Admin, Role::OverallManager, Role::Storekeeper, Role::Accountant, Role::Auditor, Role::Procurement)) {
            return;
        }
        $query->where(fn ($q) => $q->where('holder_id', $user->id)
            ->when($user->role === Role::ProjectManager, fn ($q2) => $q2->orWhereIn('project_id', Project::where('manager_id', $user->id)->select('id'))));
    }

    /** @param  Builder<Equipment>  $query */
    public function scopeByCode(Builder $query, string $code): void
    {
        $code = trim($code);
        $query->where(fn ($q) => $q->where('barcode', $code)->orWhereRaw('lower(asset_no) = ?', [mb_strtolower($code)]));
    }
}
