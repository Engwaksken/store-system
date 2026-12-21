@extends('layouts.app')
@section('title', 'Tools & equipment')
@section('content')
<div class="page-head"><div><h1>Tools &amp; equipment</h1><p>Drills, mixers, scaffolding and other items that go out to sites and come back. Each one is tracked: where it is, who has it and when it is due back.</p></div>
    <div class="actions">
        @can('register-equipment')<a class="btn" data-modal href="{{ route('equipment.create') }}"><i class="fas fa-plus"></i> Register equipment</a>
        <a class="btn secondary" href="{{ route('equipment.labels') }}"><i class="fas fa-barcode"></i> Print labels</a>@endcan
    </div></div>
<x-stats :cards="[
    ['In service', number_format($stats['total']), 'fa-toolbox', 'navy', route('equipment.index')],
    ['Available', number_format($stats['available']), 'fa-circle-check', '', route('equipment.index', ['status' => 'available'])],
    ['Out on sites', number_format($stats['out']), 'fa-person-digging', 'gold', route('equipment.index', ['status' => 'checked_out'])],
    ['Overdue', number_format($stats['overdue']), 'fa-clock', $stats['overdue'] ? 'bad' : '', route('equipment.index', ['status' => 'overdue'])],
]" />
<div class="scan-bar no-print" data-scan="open" data-open="{{ route('equipment.scan') }}" data-lookup="">
    <label class="sr-only" for="scan-equipment">Scan an asset label</label>
    <input id="scan-equipment" type="text" data-scan-input autocomplete="off" placeholder="Scan an asset label to open it" maxlength="64">
    <button type="button" class="btn secondary small" data-scan-camera hidden><i class="fas fa-camera"></i> Camera</button>
    <span class="scan-msg muted" role="status" aria-live="polite" data-scan-msg></span>
    <div data-scan-video-box hidden style="flex-basis:100%"><video class="scan-video" data-scan-video playsinline muted></video><br><button type="button" class="btn secondary small" data-scan-stop>Stop camera</button></div>
</div>
<x-list-filters :list="$list">
    <div><label for="f_status">Status</label><select id="f_status" name="status"><option value="">Any status</option>@foreach(\App\Models\Equipment::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach<option value="overdue" @selected(request('status') === 'overdue')>Overdue</option></select></div>
    @if($categories->isNotEmpty())<div><label for="f_cat">Category</label><select id="f_cat" name="category"><option value="">All categories</option>@foreach($categories as $c)<option @selected(request('category') === $c)>{{ $c }}</option>@endforeach</select></div>@endif
</x-list-filters>
@php($bulk = auth()->user()->can('delete-records'))
<div data-bulk-scope="equipment">
@if($bulk)<x-bulk-bar :action="route('equipment.bulk')" scope="equipment"><button class="btn small danger" name="action" value="delete" data-confirm="Delete the selected equipment? Items with check-out or repair history, or photos, are skipped and listed (retire those instead)." data-confirm-ok="Yes, delete"><i class="fas fa-trash-can"></i> Delete</button></x-bulk-bar>@endif
<div class="card table-wrap"><table>
    <thead><tr>@if($bulk)<th class="check-col"><input type="checkbox" data-check-all aria-label="Select all on this page"></th>@endif<th>Asset no</th><th data-cell="title">Name</th><th>Category</th><th>Status</th><th>Condition</th><th>Home store</th><th>Project</th><th>Holder</th><th>Due back</th></tr></thead>
    <tbody>@forelse($rows as $e)
        <tr @class(['low' => $e->isOverdue()])>@if($bulk)<td class="check-col"><input type="checkbox" value="{{ $e->id }}" data-row-check aria-label="Select {{ $e->asset_no }}"></td>@endif<td><a href="{{ route('equipment.show', $e) }}">{{ $e->asset_no }}</a></td><td>{{ $e->name }}</td><td>{{ $e->category }}</td>
            <td><span class="badge {{ $e->tone() }}">{{ $e->statusLabel() }}@if($e->isOverdue()) · overdue @endif</span></td>
            <td>{{ \App\Models\Equipment::CONDITIONS[$e->condition] ?? $e->condition }}</td><td>{{ $e->homeStore?->code }}</td><td>{{ $e->project?->code }}</td>
            <td>{{ $e->holderLabel() }}</td><td class="nowrap">{{ $e->due_on?->format('d M Y') }}</td></tr>
    @empty <tr><td colspan="{{ $bulk ? 10 : 9 }}" class="empty">No equipment{{ $list->isFiltered() ? ' matches these filters' : ' yet' }}.</td></tr> @endforelse</tbody>
</table></div>
</div>
<div class="pagination">{{ $rows->links() }}</div>
@endsection
