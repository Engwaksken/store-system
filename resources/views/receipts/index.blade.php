@extends('layouts.app')
@section('title', 'Stock receipts')
@section('content')
<div class="page-head"><h1>Stock receipts</h1>
    @can('manage-stock')<div class="actions"><a class="btn" data-modal href="{{ route('receipts.create') }}"><i class="fas fa-plus"></i> Purchase receipt</a><a class="btn secondary" data-modal href="{{ route('receipts.create', ['type' => 'opening']) }}"><i class="fas fa-door-open"></i> Opening balances</a></div>@endcan</div>
@php($sv = auth()->user()->can('view-stock-value'))
<x-stats :cards="[
    ['Receipts', $stats['total'], 'fa-inbox', 'navy', route('receipts.index')],
    ['Purchases', $stats['purchase'], 'fa-cart-arrow-down', '', route('receipts.index', ['type' => 'purchase'])],
    ['Opening balances', $stats['opening'], 'fa-door-open', 'gold', route('receipts.index', ['type' => 'opening'])],
    $sv ? ['Received this month ('.currency().')', ugx($stats['month_value']), 'fa-sack-dollar'] : null,
]" />
<x-list-filters :list="$list">
    <div><label for="f_type">Type</label><select id="f_type" name="type"><option value="">All types</option><option value="purchase" @selected(request('type') === 'purchase')>Purchase</option><option value="opening" @selected(request('type') === 'opening')>Opening balance</option></select></div>
</x-list-filters>
<div class="card table-wrap"><table>
    <thead><tr><th>Receipt</th><th>Type</th><th>Store</th><th>Date</th><th>Supplier</th><th>Reference</th><th class="num">Lines</th>@if($sv)<th class="num">Value ({{ currency() }})</th>@endif<th>By</th></tr></thead>
    <tbody>@forelse($receipts as $r)
        <tr><td><a href="{{ route('receipts.show', $r) }}">{{ $r->receipt_no }}</a></td><td>{{ $r->type }}</td><td>{{ $r->store->code }}</td><td>{{ $r->received_on->format('d M Y') }}</td><td>{{ $r->supplier_name }}</td><td>{{ $r->reference }}</td><td class="num">{{ $r->lines_count }}</td>@if($sv)<td class="num">{{ ugx($r->total_value) }}</td>@endif<td>{{ $r->receiver->name }}</td></tr>
    @empty <tr><td colspan="9" class="empty">No receipts{{ $list->isFiltered() ? ' match these filters' : ' yet' }}.</td></tr> @endforelse</tbody>
</table></div>
<div class="pagination">{{ $receipts->links() }}</div>
@endsection
