<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Issue voucher. Never edited; corrections go through stock adjustments.
 *
 * @property int $id
 * @property string $issue_no
 * @property int $material_request_id
 * @property int|null $project_id
 * @property int $issued_by
 * @property int $store_id
 * @property string $recipient_name
 * @property-read MaterialRequest $request
 */
class MaterialIssue extends Model
{
    use \App\Models\Concerns\HasPhotos, Immutable;

    protected $fillable = ['issue_no', 'material_request_id', 'project_id', 'issued_by', 'recipient_name', 'issued_at', 'total_value', 'notes', 'store_id', 'idempotency_key'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'total_value' => 'decimal:2', 'project_id' => 'integer', 'material_request_id' => 'integer'];
    }

    /** Store, management, finance and audit see every voucher; others only vouchers of requests they may see. */
    public function scopeVisibleTo($q, User $user)
    {
        if ($user->hasRole(Role::Admin, Role::OverallManager, Role::Accountant, Role::Auditor)) {
            return $q;
        }
        if ($user->role === Role::Storekeeper) {
            // Vouchers from the stores they run, or for the projects they serve.
            return $q->where(fn ($w) => $w->whereIn('store_id', Store::operableBy($user)->select('id'))
                ->orWhereIn('project_id', Project::visibleTo($user)->select('id')));
        }

        return $q->whereHas('request', fn ($r) => $r->visibleTo($user));
    }

    /** Headline issue figures for dashboards: vouchers and item lines issued this month, vouchers not yet acknowledged. */
    public static function statsFor(User $user): array
    {
        $month = now()->startOfMonth();
        $visible = static::query()->visibleTo($user);

        return [
            'vouchers_month' => (clone $visible)->where('issued_at', '>=', $month)->count(),
            'items_month' => MaterialIssueLine::whereIn('material_issue_id', (clone $visible)->where('issued_at', '>=', $month)->select('id'))->count(),
            'unacknowledged' => (clone $visible)->whereDoesntHave('acknowledgment')->count(),
        ];
    }

    /** @return BelongsTo<MaterialRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(MaterialRequest::class, 'material_request_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(MaterialIssueLine::class);
    }

    public function acknowledgment(): HasOne
    {
        return $this->hasOne(IssueAcknowledgment::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(StockReturn::class);
    }
}
