<?php

namespace App\Http\Controllers\Api;

use App\Models\Equipment;
use App\Models\Project;
use App\Models\User;
use App\Services\EquipmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Mobile: tools & equipment list (scoped like the web), detail with history, and status changes. */
class EquipmentController extends ApiController
{
    public function __construct(private EquipmentService $service) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('view-equipment');
        $user = $request->user();
        $query = Equipment::visibleTo($user)->with('homeStore', 'project', 'holder')
            ->when($request->filled('code'), fn ($q) => $q->byCode((string) $request->query('code')))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('asset_no', 'like', $this->like($request->query('q')))
                ->orWhere('name', 'like', $this->like($request->query('q')))))
            ->when($request->query('status') === 'overdue', fn ($q) => $q->where('status', 'checked_out')->whereDate('due_on', '<', today()))
            ->when($request->filled('status') && $request->query('status') !== 'overdue', fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->integer('project_id')))
            ->orderBy('asset_no');

        return $this->paginated($request, $query, fn ($e) => self::present($e, $user));
    }

    /** Choices for the check-out form (only people who may check equipment out need them). */
    public function options(Request $request): JsonResponse
    {
        abort_unless(Gate::allows('register-equipment'), 403);

        return response()->json([
            'projects' => Project::whereIn('status', ['planned', 'active', 'on_hold'])->orderBy('code')->get()
                ->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name])->values(),
            'users' => User::where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'conditions' => collect(Equipment::CONDITIONS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
        ]);
    }

    public function show(Request $request, Equipment $equipment): JsonResponse
    {
        Gate::authorize('view-equipment-item', $equipment);
        $equipment->load('homeStore', 'project', 'holder', 'movements.project', 'movements.holder', 'movements.actor');

        return response()->json(['data' => self::present($equipment, $request->user()) + [
            'history' => $equipment->movements->sortByDesc('id')->values()->map(fn ($m) => [
                'id' => $m->id, 'type' => $m->type, 'type_label' => $m->typeLabel(), 'project' => $m->project?->code,
                'holder' => $m->holder_id !== null ? $m->holder->name : $m->holder_name, 'due_on' => $m->due_on?->toDateString(), 'condition' => $m->condition,
                'notes' => $m->notes, 'by' => $m->actor->name, 'at' => Present::time($m->created_at),
            ]),
        ]]);
    }

    public function act(Request $request, Equipment $equipment, string $action): JsonResponse
    {
        Gate::authorize('operate-equipment', $equipment);
        $user = $request->user();
        $condition = ['required', Rule::in(array_keys(Equipment::CONDITIONS))];
        $eq = match ($action) {
            'check-out' => $this->service->checkOut($user, $equipment, $request->validate([
                'project_id' => 'required|integer|exists:projects,id', 'holder_id' => 'nullable|integer|exists:users,id',
                'holder_name' => 'nullable|string|max:255', 'due_on' => 'nullable|date', 'notes' => 'nullable|string|max:1000',
            ])),
            'check-in', 'repaired', 'found' => (function () use ($request, $user, $equipment, $action, $condition) {
                $d = $request->validate(['condition' => $condition, 'notes' => 'nullable|string|max:1000']);

                return match ($action) {
                    'check-in' => $this->service->checkIn($user, $equipment, $d['condition'], $d['notes'] ?? null),
                    'repaired' => $this->service->repaired($user, $equipment, $d['condition'], $d['notes'] ?? null),
                    default => $this->service->found($user, $equipment, $d['condition'], $d['notes'] ?? null),
                };
            })(),
            'repair', 'lost', 'retire' => (function () use ($request, $user, $equipment, $action) {
                $notes = (string) $request->validate(['notes' => 'required|string|min:3|max:1000'])['notes'];

                return match ($action) {
                    'repair' => $this->service->sendForRepair($user, $equipment, $notes),
                    'lost' => $this->service->reportLost($user, $equipment, $notes),
                    default => $this->service->retire($user, $equipment, $notes),
                };
            })(),
            default => abort(404),
        };

        return response()->json(['data' => self::present($eq->fresh(['homeStore', 'project', 'holder']), $user)]);
    }

    public static function present(Equipment $e, User $viewer): array
    {
        return [
            'id' => $e->id, 'asset_no' => $e->asset_no, 'name' => $e->name, 'category' => $e->category, 'serial_no' => $e->serial_no,
            'barcode' => $e->barcode, 'status' => $e->status, 'status_label' => $e->statusLabel(), 'overdue' => $e->isOverdue(),
            'condition' => $e->condition, 'home_store' => ['id' => $e->homeStore->id, 'code' => $e->homeStore->code, 'name' => $e->homeStore->name],
            'project' => $e->project ? ['id' => $e->project->id, 'code' => $e->project->code, 'name' => $e->project->name] : null,
            'holder' => $e->holderLabel(), 'holder_id' => $e->holder_id, 'due_on' => $e->due_on?->toDateString(),
            'checked_out_at' => Present::time($e->checked_out_at),
            'can_operate' => Gate::forUser($viewer)->allows('operate-equipment', $e),
        ];
    }
}
