<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\WorkflowException;
use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\EquipmentMovement;
use App\Models\Project;
use App\Models\Store;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Every status change of a piece of equipment. Each runs in a transaction on the locked row, checks the current
 * status, writes one append-only movement and updates the row. Storekeepers act only for equipment whose home store
 * they run; the Owner/Admin for any.
 *
 *   available ──check_out──▶ checked_out ──check_in──▶ available (or maintenance when returned damaged)
 *   available ──maintenance──▶ maintenance ──repaired──▶ available
 *   available / checked_out / maintenance ──lost──▶ lost ──found──▶ available
 *   available / maintenance / lost ──retired──▶ retired (final)
 */
class EquipmentService
{
    public function register(User $user, array $data): Equipment
    {
        $this->assertCanOperate($user, (int) $data['home_store_id']);

        return DB::transaction(function () use ($user, $data) {
            $eq = Equipment::create([...$data, 'created_by' => $user->id]);
            ActivityLog::record('equipment.created', "Equipment {$eq->asset_no} ({$eq->name}) registered", $eq);

            return $eq;
        });
    }

    public function update(User $user, Equipment $eq, array $data): Equipment
    {
        $this->assertCanOperate($user, $eq->home_store_id);
        if (isset($data['home_store_id']) && (int) $data['home_store_id'] !== $eq->home_store_id) {
            $this->assertCanOperate($user, (int) $data['home_store_id']);
        }
        $eq->update($data);
        ActivityLog::record('equipment.updated', "Equipment {$eq->asset_no} details edited", $eq);

        return $eq;
    }

    /** @param array{project_id:int, holder_id?:?int, holder_name?:?string, due_on?:?string, notes?:?string} $data */
    public function checkOut(User $user, Equipment $eq, array $data): Equipment
    {
        $holderId = empty($data['holder_id']) ? null : (int) $data['holder_id'];
        $holderName = trim((string) ($data['holder_name'] ?? '')) ?: null;
        if (! $holderId && ! $holderName) {
            throw new WorkflowException('Choose who takes it, or type their name.');
        }
        if ($holderId && ! User::whereKey($holderId)->where('is_active', true)->exists()) {
            throw new WorkflowException('The person taking it must be an active user.');
        }
        $project = Project::whereKey($data['project_id'])->whereIn('status', ['planned', 'active', 'on_hold'])->first()
            ?? throw new WorkflowException('Choose an open project.');
        if (! empty($data['due_on']) && now()->startOfDay()->gt($data['due_on'])) {
            throw new WorkflowException('The return date cannot be in the past.');
        }

        $eq = $this->transition($user, $eq, ['available'], 'check_out', function (Equipment $e) use ($project, $holderId, $holderName, $data) {
            $e->forceFill([
                'status' => 'checked_out', 'project_id' => $project->id, 'holder_id' => $holderId, 'holder_name' => $holderId ? null : $holderName,
                'checked_out_at' => now(), 'due_on' => $data['due_on'] ?? null,
            ]);

            return ['project_id' => $project->id, 'holder_id' => $holderId, 'holder_name' => $holderId ? null : $holderName,
                'due_on' => $data['due_on'] ?? null, 'condition' => $e->condition, 'notes' => $data['notes'] ?? null];
        });
        if ($holderId) {
            app(WorkflowNotifier::class)->send(User::whereKey($holderId)->get(), "Equipment in your care: {$eq->asset_no}",
                "{$eq->name} ({$eq->asset_no}) was checked out to you for project {$project->code}"
                .($eq->due_on ? ', due back on '.$eq->due_on->format('d M Y') : '').'. You are responsible for it until it is returned.',
                route('equipment.show', $eq), 'Open equipment');
        }

        return $eq;
    }

    /** Returned to the home store. Returned "damaged" goes straight to maintenance. */
    public function checkIn(User $user, Equipment $eq, string $condition, ?string $notes = null): Equipment
    {
        $this->assertCondition($condition);
        if ($condition === 'damaged' && blank($notes)) {
            throw new WorkflowException('Say what is damaged.');
        }

        return $this->transition($user, $eq, ['checked_out'], 'check_in', function (Equipment $e) use ($condition, $notes) {
            $row = ['project_id' => $e->project_id, 'holder_id' => $e->holder_id, 'holder_name' => $e->holder_name,
                'store_id' => $e->home_store_id, 'condition' => $condition, 'notes' => $notes];
            $e->forceFill([
                'status' => $condition === 'damaged' ? 'maintenance' : 'available', 'condition' => $condition,
                'project_id' => null, 'holder_id' => null, 'holder_name' => null, 'checked_out_at' => null, 'due_on' => null,
            ]);

            return $row;
        });
    }

    public function sendForRepair(User $user, Equipment $eq, string $notes): Equipment
    {
        $this->requireReason($notes, 'Say what needs repairing.');

        return $this->transition($user, $eq, ['available'], 'maintenance', function (Equipment $e) use ($notes) {
            $e->forceFill(['status' => 'maintenance']);

            return ['notes' => $notes, 'condition' => $e->condition];
        });
    }

    public function repaired(User $user, Equipment $eq, string $condition, ?string $notes = null): Equipment
    {
        $this->assertCondition($condition);

        return $this->transition($user, $eq, ['maintenance'], 'repaired', function (Equipment $e) use ($condition, $notes) {
            $e->forceFill(['status' => 'available', 'condition' => $condition]);

            return ['condition' => $condition, 'notes' => $notes, 'store_id' => $e->home_store_id];
        });
    }

    public function reportLost(User $user, Equipment $eq, string $notes): Equipment
    {
        $this->requireReason($notes, 'Say how it was lost and who last had it.');

        $eq = $this->transition($user, $eq, ['available', 'checked_out', 'maintenance'], 'lost', function (Equipment $e) use ($notes) {
            $row = ['project_id' => $e->project_id, 'holder_id' => $e->holder_id, 'holder_name' => $e->holder_name, 'notes' => $notes];
            $e->forceFill(['status' => 'lost', 'project_id' => null, 'holder_id' => null, 'holder_name' => null, 'checked_out_at' => null, 'due_on' => null]);

            return $row;
        });
        $notifier = app(WorkflowNotifier::class);
        $notifier->send($notifier->role(Role::Admin, Role::OverallManager)->where('id', '!=', $user->id), "Equipment lost: {$eq->asset_no}",
            "{$user->name} reported {$eq->name} ({$eq->asset_no}) lost: {$notes}", route('equipment.show', $eq), 'Open equipment', 'bad');

        return $eq;
    }

    public function found(User $user, Equipment $eq, string $condition, ?string $notes = null): Equipment
    {
        $this->assertCondition($condition);

        return $this->transition($user, $eq, ['lost'], 'found', function (Equipment $e) use ($condition, $notes) {
            $e->forceFill(['status' => $condition === 'damaged' ? 'maintenance' : 'available', 'condition' => $condition]);

            return ['condition' => $condition, 'notes' => $notes, 'store_id' => $e->home_store_id];
        });
    }

    public function retire(User $user, Equipment $eq, string $notes): Equipment
    {
        $this->requireReason($notes, 'Say why it is retired (worn out, written off, sold...).');

        return $this->transition($user, $eq, ['available', 'maintenance', 'lost'], 'retired', function (Equipment $e) use ($notes) {
            $e->forceFill(['status' => 'retired']);

            return ['notes' => $notes];
        });
    }

    public function canOperate(User $user, Equipment $eq): bool
    {
        return $user->is_active && ($user->isAdmin()
            || ($user->role === Role::Storekeeper && Store::operableBy($user)->whereKey($eq->home_store_id)->exists()));
    }

    // ------------------------------------------------------------------ internals

    /** @param callable(Equipment): array<string, mixed> $apply  changes the row and returns the movement's columns */
    private function transition(User $user, Equipment $eq, array $from, string $type, callable $apply): Equipment
    {
        $this->assertCanOperate($user, $eq->home_store_id);

        return DB::transaction(function () use ($user, $eq, $from, $type, $apply) {
            $eq = Equipment::whereKey($eq->id)->lockForUpdate()->firstOrFail();
            if (! in_array($eq->status, $from, true)) {
                throw new WorkflowException("{$eq->asset_no} is {$eq->statusLabel()}; it cannot be ".mb_strtolower(EquipmentMovement::TYPES[$type]).' now.');
            }
            $row = $apply($eq);
            $eq->save();
            EquipmentMovement::create(['equipment_id' => $eq->id, 'type' => $type, 'actor_id' => $user->id, ...$row]);
            ActivityLog::record('equipment.'.$type, "Equipment {$eq->asset_no}: ".EquipmentMovement::TYPES[$type]
                .($eq->project_id ? ' (project '.$eq->project?->code.')' : ''), $eq);

            return $eq;
        });
    }

    private function assertCanOperate(User $user, int $storeId): void
    {
        if (! $user->is_active || ! $user->hasRole(Role::Admin, Role::Storekeeper)) {
            throw new AuthorizationException('Only the storekeeper or the Owner/Admin can do that.');
        }
        if (! $user->isAdmin()) {
            Store::assertOperable($user, $storeId);
        }
    }

    private function assertCondition(string $condition): void
    {
        if (! array_key_exists($condition, Equipment::CONDITIONS)) {
            throw new WorkflowException('Choose the condition.');
        }
    }

    private function requireReason(?string $notes, string $message): void
    {
        if (mb_strlen(trim((string) $notes)) < 3) {
            throw new WorkflowException($message);
        }
    }
}
