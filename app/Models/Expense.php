<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cash expense paid directly for a project. Never includes store purchases (MVP_SCOPE D9).
 *
 * @property int $id
 * @property int|null $project_id
 * @property Carbon $incurred_on
 * @property string $amount
 * @property string|null $reference
 * @property string|null $description
 * @property-read Project|null $project
 * @property-read ExpenseCategory|null $category
 */
class Expense extends Model
{
    public const PAYMENT_MODES = ['cash', 'bank_transfer', 'mobile_money', 'cheque'];

    protected $fillable = ['project_id', 'category_id', 'incurred_on', 'amount', 'payment_mode', 'reference', 'description', 'receipt_path', 'recorded_by', 'cost_code_id', 'expense_claim_id'];

    protected function casts(): array
    {
        return ['incurred_on' => 'date', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return match ($user->role) {
            Role::Admin, Role::OverallManager, Role::Accountant, Role::Auditor => $q,
            Role::ProjectManager => $q->whereHas('project', fn ($p) => $p->where('manager_id', $user->id)),
            default => $q->whereRaw('1 = 0'),
        };
    }

    /** @return BelongsTo<CostCode, $this> */
    public function costCode(): BelongsTo
    {
        return $this->belongsTo(CostCode::class);
    }

    /** @return BelongsTo<ExpenseClaim, $this> */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }
}
