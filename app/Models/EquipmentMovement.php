<?php

namespace App\Models;

use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only history of one piece of equipment.
 *
 * @property int $id
 * @property int $equipment_id
 * @property string $type
 * @property int|null $project_id
 * @property int|null $holder_id
 * @property string|null $holder_name
 * @property int|null $store_id
 * @property Carbon|null $due_on
 * @property string|null $condition
 * @property string|null $notes
 * @property int $actor_id
 * @property-read Project|null $project
 * @property-read User|null $holder
 * @property-read Store|null $store
 * @property-read User $actor
 * @property Carbon $created_at
 */
class EquipmentMovement extends Model
{
    use Immutable;

    public const UPDATED_AT = null;

    public const TYPES = [
        'check_out' => 'Checked out', 'check_in' => 'Returned', 'maintenance' => 'Sent for repair', 'repaired' => 'Back from repair',
        'lost' => 'Reported lost', 'found' => 'Found', 'retired' => 'Retired',
    ];

    protected $fillable = ['equipment_id', 'type', 'project_id', 'holder_id', 'holder_name', 'store_id', 'due_on', 'condition', 'notes', 'actor_id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Equipment, $this> */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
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

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
