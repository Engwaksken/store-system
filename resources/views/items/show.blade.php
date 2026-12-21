@extends('layouts.app')
@section('title', $item->name)
@section('content')
<div class="page-head"><div><x-back-link :href="route('items.index')">Stock &amp; items</x-back-link><h1>{{ $item->name }}</h1><p>{{ $item->sku }}@if($item->barcode) · barcode {{ $item->barcode }}@endif · {{ $item->category->name }}</p></div>
    <div class="actions">@if(auth()->user()->can('manage-items') || auth()->user()->can('manage-stock'))<a class="btn secondary" href="{{ route('items.labels', ['ids' => [$item->id]]) }}"><i class="fas fa-barcode"></i> Print label</a>@endif
    @can('manage-items')<a class="btn secondary" data-modal href="{{ route('items.edit', $item) }}"><i class="fas fa-pen"></i> Edit item</a>@endcan</div></div>
@php($stocked = $item->balances->where('on_hand', '!=', 0))
<x-stats :cards="[
    ['On hand', qty($item->onHand()).' '.$item->unit->abbreviation, 'fa-box', $item->isLowStock() ? 'bad' : '', '#by-store'],
    ['Minimum level', qty($item->min_level), 'fa-arrow-down-short-wide', 'gold'],
    auth()->user()->can('view-stock-value') ? ['Average cost ('.currency().')', ugx($item->avg_cost), 'fa-scale-balanced', 'navy'] : null,
    ['Stores holding stock', number_format($stocked->count()), 'fa-warehouse', '', '#by-store'],
]" />
<x-tabs id="item-show">
    <x-tab title="By store" icon="fa-warehouse" :count="$stocked->count()" name="stores">
        @if($stocked->isNotEmpty())
        <div class="table-wrap"><table>
            <thead><tr><th>Store</th><th class="num">On hand</th></tr></thead>
            <tbody>@foreach($stocked->sortBy('store_id') as $b)<tr><td><a href="{{ route('stores.show', $b->store_id) }}">{{ $b->store->label() }}</a></td><td class="num">{{ qty($b->on_hand) }}</td></tr>@endforeach</tbody>
        </table></div>
        @else
        <p class="muted">No stock in any store.</p>
        @endif
    </x-tab>
    <x-tab title="Units" icon="fa-ruler-combined" :count="$item->conversions->count() ?: null" name="units">
        <p class="muted">Stock is kept in <strong>{{ $item->unit->name }} ({{ $item->unit->abbreviation }})</strong>. Add the other units this item is bought or requested in; forms then offer them and convert to {{ $item->unit->abbreviation }} automatically.</p>
        @if($item->conversions->isNotEmpty())
        <div class="table-wrap"><table>
            <thead><tr><th>Unit</th><th class="num">Equals</th>@can('manage-items')<th></th>@endcan</tr></thead>
            <tbody>@foreach($item->conversions as $c)
                <tr><td>1 {{ $c->unit->name }} ({{ $c->unit->abbreviation }})</td><td class="num">{{ \App\Support\Decimal::trim((string) $c->factor) }} {{ $item->unit->abbreviation }}</td>
                    @can('manage-items')<td class="right"><form method="POST" action="{{ route('items.units.destroy', [$item, $c]) }}" class="inline-form">@csrf @method('DELETE')<button class="btn small danger" data-confirm="Remove the unit {{ $c->unit->abbreviation }} from {{ $item->name }}? Past documents are unchanged."><i class="fas fa-trash"></i> Remove</button></form></td>@endcan</tr>
            @endforeach</tbody>
        </table></div>
        @endif
        @can('manage-items')
        <form method="POST" action="{{ route('items.units.store', $item) }}" class="form-grid" style="max-width:560px;align-items:end">
            @csrf
            <div class="field"><label for="conv_unit">1 ...</label><select id="conv_unit" name="unit_id" required><option value="">Choose a unit</option>@foreach($allUnits->where('id', '!=', $item->unit_id) as $u)<option value="{{ $u->id }}" @selected(old('unit_id') == $u->id)>{{ $u->name }} ({{ $u->abbreviation }})</option>@endforeach</select></div>
            <div class="field"><label for="conv_factor">equals how many {{ $item->unit->abbreviation }}</label><input id="conv_factor" type="number" step="0.0001" min="0.0001" name="factor" value="{{ old('factor') }}" required placeholder="e.g. 50"></div>
            <div class="field"><button class="btn"><i class="fas fa-plus"></i> Add unit</button></div>
        </form>
        <p class="hint">Missing a unit (e.g. tonne, truck, bundle)? @can('manage-catalog')<a href="{{ route('catalog.setup') }}">Add it under Catalog setup</a>.@else Ask the Owner/Admin to add it under Catalog setup.@endcan</p>
        @endcan
    </x-tab>

    <x-tab title="Stock ledger" icon="fa-book" name="ledger">
        @if($movements)
        <div class="table-wrap"><table>
            <thead><tr><th>Date</th><th>Store</th><th>Type</th><th class="num">Change</th><th class="num">Store balance</th>@can('view-stock-value')<th class="num">Unit cost</th>@endcan<th>Project</th><th>Source</th><th>By</th></tr></thead>
            <tbody>@forelse($movements as $m)
                <tr><td class="nowrap">{{ local_time($m->created_at, 'Y-m-d H:i') }}</td><td>{{ $m->store->code }}</td><td>{{ str_replace('_', ' ', $m->movement_type) }}</td><td class="num">{{ $m->qty_delta > 0 ? '+' : '' }}{{ qty($m->qty_delta) }}</td><td class="num">{{ qty($m->balance_after) }}</td>
                    @can('view-stock-value')<td class="num">{{ ugx($m->unit_cost) }}</td>@endcan<td>{{ $m->project?->code }}</td>
                    <td>@switch($m->source_type)
                        @case('material_issue')<a href="{{ route('issues.show', $m->source_id) }}">Voucher</a>@break
                        @case('stock_receipt')<a href="{{ route('receipts.show', $m->source_id) }}">Receipt</a>@break
                        @case('stock_transfer')<a href="{{ route('transfers.show', $m->source_id) }}">Transfer</a>@break
                        @case('stock_return')<a href="{{ route('returns.show', $m->source_id) }}">Return</a>@break
                        @default Adjustment
                    @endswitch</td>
                    <td>{{ $m->actor->name }}</td></tr>
            @empty <tr><td colspan="9" class="empty">No movements yet.</td></tr> @endforelse</tbody>
        </table></div><div class="pagination">{{ $movements->links() }}</div>
        @endif
    </x-tab>
</x-tabs>
@endsection
