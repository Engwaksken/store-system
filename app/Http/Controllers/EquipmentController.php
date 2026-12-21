<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\Project;
use App\Models\Store;
use App\Models\User;
use App\Services\EquipmentService;
use App\Services\RecordDeletion;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Tools & equipment register, check-out to a project / person, return, repair, loss and retirement. */
class EquipmentController extends Controller
{
    public function __construct(private EquipmentService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('view-equipment');
        $user = $request->user();
        $visible = fn () => Equipment::visibleTo($user);
        $query = $visible()->with('homeStore', 'project', 'holder')
            ->when($request->filled('status'), fn ($q) => $request->query('status') === 'overdue'
                ? $q->where('status', 'checked_out')->whereDate('due_on', '<', today())
                : $q->where('status', $request->query('status')))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->query('category')))
            ->orderBy('asset_no');
        $stats = [
            'total' => $visible()->where('status', '!=', 'retired')->count(),
            'available' => $visible()->where('status', 'available')->count(),
            'out' => $visible()->where('status', 'checked_out')->count(),
            'overdue' => $visible()->where('status', 'checked_out')->whereDate('due_on', '<', today())->count(),
            'repair' => $visible()->where('status', 'maintenance')->count(),
        ];

        return ListPage::make($request, $query, 'Tools & equipment')
            ->project('project_id')->store('home_store_id', 'Home store')
            ->search(['asset_no', 'name', 'serial_no', 'barcode', 'holder_name'], 'Asset no, name, serial or holder')
            ->columns([
                'Asset no' => fn ($e) => $e->asset_no, 'Name' => fn ($e) => $e->name, 'Category' => fn ($e) => $e->category,
                'Serial no' => fn ($e) => $e->serial_no, 'Status' => fn ($e) => $e->statusLabel().($e->isOverdue() ? ' (overdue)' : ''),
                'Condition' => fn ($e) => Equipment::CONDITIONS[$e->condition] ?? $e->condition, 'Home store' => fn ($e) => $e->homeStore?->code,
                'Project' => fn ($e) => $e->project?->code, 'Holder' => fn ($e) => $e->holderLabel(),
                'Due back' => fn ($e) => $e->due_on?->format('Y-m-d'),
            ])
            ->respond(fn ($rows, $list) => view('equipment.index', [
                'rows' => $rows, 'list' => $list, 'stats' => $stats,
                'categories' => Equipment::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            ]));
    }

    public function create(Request $request)
    {
        Gate::authorize('register-equipment');

        return view('equipment.form', ['equipment' => new Equipment(['condition' => 'good']), ...$this->formOptions($request)]);
    }

    public function store(Request $request)
    {
        Gate::authorize('register-equipment');
        $eq = $this->service->register($request->user(), $this->validated($request));

        return redirect()->route('equipment.show', $eq)->with('status', "Equipment {$eq->asset_no} registered.");
    }

    public function show(Request $request, Equipment $equipment)
    {
        Gate::authorize('view-equipment-item', $equipment);
        $equipment->load('homeStore', 'project', 'holder', 'movements.project', 'movements.holder', 'movements.actor', 'movements.store');
        $canOperate = Gate::allows('operate-equipment', $equipment);

        return view('equipment.show', [
            'equipment' => $equipment, 'canOperate' => $canOperate,
            'projects' => $canOperate ? Project::whereIn('status', ['planned', 'active', 'on_hold'])->orderBy('code')->get() : collect(),
            'users' => $canOperate ? User::where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function edit(Request $request, Equipment $equipment)
    {
        Gate::authorize('operate-equipment', $equipment);

        return view('equipment.form', ['equipment' => $equipment, ...$this->formOptions($request)]);
    }

    public function update(Request $request, Equipment $equipment)
    {
        Gate::authorize('operate-equipment', $equipment);
        $this->service->update($request->user(), $equipment, $this->validated($request, $equipment));

        return redirect()->route('equipment.show', $equipment)->with('status', 'Equipment details saved.');
    }

    /** One endpoint per status change; the service checks the status and the store. */
    public function act(Request $request, Equipment $equipment, string $action)
    {
        Gate::authorize('operate-equipment', $equipment);
        $user = $request->user();
        $condition = ['required', Rule::in(array_keys(Equipment::CONDITIONS))];
        $eq = match ($action) {
            'check-out' => $this->service->checkOut($user, $equipment, $request->validate([
                'project_id' => 'required|integer|exists:projects,id', 'holder_id' => 'nullable|integer|exists:users,id',
                'holder_name' => 'nullable|string|max:255', 'due_on' => 'nullable|date', 'notes' => 'nullable|string|max:1000',
            ])),
            'check-in' => $this->service->checkIn($user, $equipment, ...$this->conditionAndNotes($request, $condition)),
            'repaired' => $this->service->repaired($user, $equipment, ...$this->conditionAndNotes($request, $condition)),
            'found' => $this->service->found($user, $equipment, ...$this->conditionAndNotes($request, $condition)),
            'repair' => $this->service->sendForRepair($user, $equipment, $this->notes($request)),
            'lost' => $this->service->reportLost($user, $equipment, $this->notes($request)),
            'retire' => $this->service->retire($user, $equipment, $this->notes($request)),
            default => abort(404),
        };

        return redirect()->route('equipment.show', $eq)->with('status', "{$eq->asset_no} is now: {$eq->statusLabel()}.");
    }

    /** Printable labels: QR + barcode of the asset number (or the equipment's own barcode). */
    public function labels(Request $request)
    {
        abort_unless(Gate::allows('register-equipment'), 403);
        $ids = array_map('intval', (array) $request->query('ids', []));
        $rows = Equipment::where('status', '!=', 'retired')->when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('asset_no')->limit(500)->get();

        return view('equipment.labels', ['rows' => $rows]);
    }

    /** Scan box: open the equipment with that asset number / barcode. */
    public function scan(Request $request)
    {
        Gate::authorize('view-equipment');
        $code = (string) $request->validate(['code' => 'required|string|max:64'])['code'];
        $eq = Equipment::visibleTo($request->user())->byCode($code)->first();

        return $eq
            ? redirect()->route('equipment.show', $eq)
            : redirect()->route('equipment.index', ['q' => $code])->withErrors(['code' => "No equipment has the code {$code}."]);
    }

    /** @return array{0:string, 1:?string} */
    private function conditionAndNotes(Request $request, array $conditionRule): array
    {
        $d = $request->validate(['condition' => $conditionRule, 'notes' => 'nullable|string|max:1000']);

        return [$d['condition'], $d['notes'] ?? null];
    }

    private function notes(Request $request): string
    {
        return (string) $request->validate(['notes' => 'required|string|min:3|max:1000'])['notes'];
    }

    private function formOptions(Request $request): array
    {
        $user = $request->user();

        return [
            'stores' => ($user->isAdmin() ? Store::where('is_active', true) : Store::operableBy($user))->orderBy('id')->get(),
            'categories' => Equipment::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ];
    }

    private function validated(Request $request, ?Equipment $eq = null): array
    {
        return $request->validate([
            'asset_no' => ['required', 'string', 'max:40', Rule::unique('equipment')->ignore($eq?->id)],
            'name' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'serial_no' => 'nullable|string|max:100',
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[\x21-\x7E]+$/', Rule::unique('equipment')->ignore($eq?->id)],
            'purchased_on' => 'nullable|date|before_or_equal:today',
            'purchase_cost' => 'nullable|numeric|min:0',
            'condition' => ['required', Rule::in(array_keys(Equipment::CONDITIONS))],
            'home_store_id' => 'required|integer|exists:stores,id',
            'notes' => 'nullable|string|max:1000',
        ]);
    }

    /** Owner/Admin select-and-delete: each ticked record is checked on its own (RecordDeletion) and skipped with the reason. */
    public function bulk(Request $request, RecordDeletion $deletion)
    {
        Gate::authorize('delete-records');
        $request->validate(['action' => 'required|in:delete']);
        $items = Equipment::whereIn('id', $this->bulkIds($request))->orderBy('id')->get();

        return $this->bulkApply($items, fn ($e) => $e->asset_no, fn ($r) => $deletion->equipment($request->user(), $r), 'equipment item', 'deleted');
    }
}
