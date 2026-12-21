@extends('layouts.app')
@section('title', 'Returns to store')
@section('content')
<div class="page-head"><div><h1>Returns to store</h1><p>Unused material brought back from site. Recorded against the original voucher; the project is credited at the issue cost.</p></div></div>
@php($sv = auth()->user()->can('view-stock-value'))
<x-stats :cards="[
    ['Returns', $stats['total'], 'fa-rotate-left', 'navy', route('returns.index')],
    ['This month', $stats['month'], 'fa-calendar-day', '', route('returns.index', ['period' => 'this_month'])],
    $sv ? ['Value returned ('.currency().')', ugx($stats['value']), 'fa-sack-dollar', 'gold'] : null,
]" />
<x-list-filters :list="$list" />
<div class="card table-wrap"><table>
    <thead><tr><th>Return</th><th>Date</th><th>Voucher</th><th>Project</th><th>Store</th><th>Returned by</th>@if($sv)<th class="num">Value ({{ currency() }})</th>@endif<th>Received by</th></tr></thead>
    <tbody>@forelse($returns as $r)
        <tr><td><a href="{{ route('returns.show', $r) }}">{{ $r->return_no }}</a></td><td class="nowrap">{{ $r->returned_at->format('d M Y') }}</td>
            <td><a href="{{ route('issues.show', $r->issue) }}">{{ $r->issue->issue_no }}</a></td><td>{{ $r->project->code }}</td><td>{{ $r->store->code }}</td>
            <td>{{ $r->returned_by_name }}</td>@if($sv)<td class="num">{{ ugx($r->total_value) }}</td>@endif<td>{{ $r->receiver->name }}</td></tr>
    @empty <tr><td colspan="8" class="empty">{{ $list->isFiltered() ? 'No returns match these filters.' : 'No returns yet. Start one from an issue voucher.' }}</td></tr> @endforelse</tbody>
</table></div>
<div class="pagination">{{ $returns->links() }}</div>
@endsection
