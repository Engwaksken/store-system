@extends('layouts.app')
@section('title', 'Expenses')
@section('content')
<div class="page-head"><div><h1>Project expenses</h1><p>Cash paid directly for projects. Store stock purchases are recorded as stock receipts instead.</p></div>
    @can('record-expense')<a class="btn" data-modal href="{{ route('expenses.create') }}"><i class="fas fa-plus"></i> Record expense</a>@endcan</div>
<x-stats :cards="[
    ['Expenses (filtered)', number_format($stats['count']), 'fa-receipt', 'navy', route('expenses.index')],
    ['Total (filtered, '.currency().')', ugx($total), 'fa-money-bill-wave', '', route('expenses.index')],
    ['This month ('.currency().')', ugx($stats['month']), 'fa-calendar-day', 'gold', route('expenses.index', ['period' => 'this_month'])],
    ['Without proof', $stats['no_proof'], 'fa-paperclip', $stats['no_proof'] ? 'bad' : '', route('expenses.index', ['proof' => 'none'])],
]" />
<x-list-filters :list="$list">
    <div><label for="f_category">Category</label><select id="f_category" name="category_id"><option value="">All categories</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
</x-list-filters>
<div class="card table-wrap"><table>
    <thead><tr><th>Date</th><th>Project</th><th>Category</th><th>Description</th><th>Mode</th><th>Ref</th><th class="num">Amount ({{ currency() }})</th><th>Proof</th><th></th></tr></thead>
    <tbody>@forelse($expenses as $e)
        <tr><td class="nowrap">{{ $e->incurred_on->format('d M Y') }}</td><td>{{ $e->project->code }}</td><td>{{ $e->category->name }}</td><td>{{ $e->description }}</td><td>{{ str_replace('_', ' ', $e->payment_mode) }}</td><td>{{ $e->reference }}</td>
            <td class="num">{{ ugx($e->amount) }}</td><td>@if($e->receipt_path)<a href="{{ route('expenses.proof', $e) }}"><i class="fas fa-paperclip"></i> file</a>@endif</td>
            <td>@can('record-expense')<a class="btn-icon" data-modal href="{{ route('expenses.edit', $e) }}" title="Edit expense" aria-label="Edit expense {{ $e->reference }}"><i class="fas fa-pen"></i></a>@endcan</td></tr>
    @empty <tr><td colspan="9" class="empty">No expenses{{ $list->isFiltered() ? ' match these filters' : '' }}.</td></tr> @endforelse</tbody>
    <tfoot><tr><td colspan="6">Total (filtered)</td><td class="num">{{ ugx($total) }}</td><td colspan="2"></td></tr></tfoot>
</table></div>
<div class="pagination">{{ $expenses->links() }}</div>
@endsection
