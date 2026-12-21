@extends('layouts.app')
@section('title', 'Cost codes')
@section('content')
<div class="page-head"><div><h1>Cost codes</h1><p>Company-wide codes for project budgets, BOQ lines, purchase orders and expenses.</p></div>
    @can('manage-cost-codes')<div class="actions"><button type="button" class="btn" data-modal-target="#cc-create"><i class="fas fa-plus"></i> Add cost code</button></div>@endcan</div>
<x-stats :cards="[
    ['Cost codes', $stats['total'], 'fa-hashtag', 'navy', route('cost-codes.index')],
    ['Active', $stats['active'], 'fa-circle-check', '', route('cost-codes.index', ['status' => 'active'])],
    ['Inactive', $stats['inactive'], 'fa-circle-pause', 'gold', route('cost-codes.index', ['status' => 'inactive'])],
    ['Categories used', $stats['categories'], 'fa-layer-group'],
]" />
<x-list-filters :list="$list">
    <div><label for="f_category">Category</label><select id="f_category" name="category"><option value="">All categories</option>@foreach(\App\Models\CostCode::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label for="f_status">Status</label><select id="f_status" name="status"><option value="">All</option><option value="active" @selected(request('status') === 'active')>Active</option><option value="inactive" @selected(request('status') === 'inactive')>Inactive</option></select></div>
</x-list-filters>
@php($bulk = auth()->user()->can('manage-cost-codes'))
<div data-bulk-scope="cost-codes">
@if($bulk)<x-bulk-bar :action="route('cost-codes.bulk')" scope="cost-codes"><button class="btn small danger" name="action" value="delete" data-confirm="Delete the selected cost codes? Codes used by a budget, expense, claim or order are skipped and listed." data-confirm-ok="Yes, delete"><i class="fas fa-trash-can"></i> Delete</button></x-bulk-bar>@endif
<div class="card table-wrap"><table>
    <thead><tr>@if($bulk)<th class="check-col"><input type="checkbox" data-check-all aria-label="Select all on this page"></th>@endif<th>Code</th><th data-cell="title">Name</th><th>Category</th><th>Status</th>@can('manage-cost-codes')<th></th>@endcan</tr></thead>
    <tbody>@forelse($codes as $c)
        <tr>@if($bulk)<td class="check-col"><input type="checkbox" value="{{ $c->id }}" data-row-check aria-label="Select {{ $c->code }}"></td>@endif<td>{{ $c->code }}</td><td>{{ $c->name }}</td><td>{{ \App\Models\CostCode::CATEGORIES[$c->category] ?? $c->category }}</td>
            <td>@if($c->is_active)<span class="badge approved">Active</span>@else<span class="badge muted">Inactive</span>@endif</td>
            @can('manage-cost-codes')<td class="right"><button type="button" class="btn-icon" data-modal-target="#cc-edit-{{ $c->id }}" title="Edit {{ $c->code }}" aria-label="Edit {{ $c->code }}"><i class="fas fa-pen"></i></button>
                <template id="cc-edit-{{ $c->id }}" data-title="Edit cost code {{ $c->code }}">
                    <form method="POST" action="{{ route('cost-codes.update', $c) }}">@csrf @method('PUT')
                        <div class="field"><label for="cc_name_{{ $c->id }}">Name</label><input id="cc_name_{{ $c->id }}" type="text" name="name" value="{{ $c->name }}" required></div>
                        <div class="field"><label for="cc_cat_{{ $c->id }}">Category</label><select id="cc_cat_{{ $c->id }}" name="category">@foreach(\App\Models\CostCode::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected($c->category === $k)>{{ $v }}</option>@endforeach</select></div>
                        <div class="field"><input type="hidden" name="is_active" value="0"><label class="check"><input type="checkbox" name="is_active" value="1" @checked($c->is_active)> Active</label>
                            <div class="hint">Inactive codes stay on old records but cannot be chosen for new ones.</div></div>
                        <button class="btn">Save</button>
                    </form>
                </template></td>@endcan</tr>
    @empty <tr><td colspan="{{ 5 + ($bulk ? 1 : 0) }}" class="empty">{{ $list->isFiltered() ? 'No cost codes match these filters.' : 'No cost codes yet.' }}</td></tr> @endforelse</tbody>
</table></div>
<div class="pagination">{{ $codes->links() }}</div>
</div>
@can('manage-cost-codes')
<template id="cc-create" data-title="Add cost code">
    <form method="POST" action="{{ route('cost-codes.store') }}">@csrf
        <div class="form-grid">
            <div class="field"><label for="code">Code</label><input id="code" type="text" name="code" required maxlength="20" placeholder="e.g. 03-CONC"></div>
            <div class="field"><label for="category">Category</label><select id="category" name="category">@foreach(\App\Models\CostCode::CATEGORIES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        </div>
        <div class="field"><label for="name">Name</label><input id="name" type="text" name="name" required></div>
        <button class="btn">Add cost code</button>
    </form>
</template>
@endcan
@endsection
