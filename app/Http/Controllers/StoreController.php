<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\StoreRequest;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\Store;
use App\Models\User;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StoreController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Store::class);
        $mine = Store::operableBy($request->user())->pluck('id');
        $query = Store::with('project', 'users')->withCount(['balances as stocked_items' => fn ($q) => $q->where('on_hand', '>', 0)])
            ->when(in_array($request->query('status'), ['active', 'inactive'], true), fn ($q) => $q->where('is_active', $request->query('status') === 'active'))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->when($request->boolean('mine'), fn ($q) => $q->whereIn('id', $mine))
            ->orderBy('id');

        $stats = [
            'total' => Store::count(),
            'active' => Store::where('is_active', true)->count(),
            'site' => Store::where('type', 'site')->count(),
            'mine' => $mine->count(),
        ];

        return ListPage::make($request, $query, 'Stores')
            ->project('project_id')->search(['code', 'name', 'location'], 'Code, name or location')
            ->columns([
                'Code' => fn ($s) => $s->code, 'Name' => fn ($s) => $s->name, 'Type' => fn ($s) => Store::TYPES[$s->type] ?? $s->type,
                'Project' => fn ($s) => $s->project?->code, 'Location' => fn ($s) => $s->location,
                'Storekeepers' => fn ($s) => $s->users->pluck('name')->implode(', '), 'Items in stock' => [fn ($s) => $s->stocked_items, 'number'],
                'Status' => fn ($s) => $s->is_active ? 'Active' : 'Inactive',
            ])
            ->respond(fn ($stores, $list) => view('stores.index', ['stores' => $stores, 'list' => $list, 'mine' => $mine, 'stats' => $stats]));
    }

    public function create()
    {
        Gate::authorize('create', Store::class);

        return view('stores.form', ['store' => new Store(['is_active' => true, 'type' => 'central']), ...$this->options()]);
    }

    public function store(StoreRequest $request)
    {
        $store = Store::create($request->storeData());
        $user = $request->user();
        if ($user->isAdmin()) {
            $store->users()->sync($request->validated('user_ids', []));
        } else {
            $store->users()->attach($user->id); // a storekeeper who opens a store operates it
        }
        ActivityLog::record('store.created', "Store {$store->code} created", $store);

        return redirect()->route('stores.show', $store)->with('status', "Store {$store->code} created.");
    }

    public function show(Request $request, Store $store)
    {
        Gate::authorize('view', $store);
        $balances = $store->balances()->with('item.unit')->where('on_hand', '!=', 0)
            ->get()->sortBy(fn ($b) => $b->item->name)->values();

        return view('stores.show', [
            'store' => $store->load('project', 'users'),
            'balances' => $balances,
            'value' => $balances->reduce(fn ($c, $b) => bcadd($c, bcmul((string) $b->on_hand, (string) $b->item->avg_cost, 2), 2), '0'),
            'canOperate' => $store->isOperableBy($request->user()),
        ]);
    }

    public function edit(Store $store)
    {
        Gate::authorize('update', $store);

        return view('stores.form', ['store' => $store->load('users'), ...$this->options()]);
    }

    public function update(StoreRequest $request, Store $store)
    {
        $data = $request->storeData();
        if ($store->id === Store::DEFAULT_ID) {
            $data['is_active'] = true; // the main store holds legacy history and is the default for older documents
            $data['type'] = 'central';
            $data['project_id'] = null;
        }
        $store->update($data);
        if ($request->user()->can('assignUsers', $store) && $request->has('user_ids')) {
            $store->users()->sync($request->validated('user_ids', []));
        }
        ActivityLog::record('store.updated', "Store {$store->code} updated", $store);

        return redirect()->route('stores.show', $store)->with('status', 'Store updated.');
    }

    private function options(): array
    {
        return [
            'projects' => Project::whereIn('status', ['planned', 'active', 'on_hold'])->orderBy('code')->get(),
            'storekeepers' => User::where('role', Role::Storekeeper)->where('is_active', true)->orderBy('name')->get(),
        ];
    }

    /** Owner/Admin: delete the ticked stores that never held stock. The main store is never deleted. */
    public function bulk(Request $request)
    {
        Gate::authorize('delete-stores');
        $stores = Store::whereIn('id', $this->bulkIds($request))->orderBy('code')->get();

        return $this->bulkApply($stores, fn ($s) => $s->code, fn (Store $s) => $this->deleteUnused($s, $s->code, fn () => match (true) {
            $s->id === Store::DEFAULT_ID => 'the main store cannot be deleted',
            $s->stockMovements()->exists() => 'has stock history; deactivate it instead',
            $s->balances()->where('on_hand', '!=', 0)->exists() => 'still holds stock',
            default => null,
        }, fn () => $s->balances()->delete()), 'store', 'deleted');
    }
}
