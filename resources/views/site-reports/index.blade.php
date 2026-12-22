@extends('layouts.app')
@section('title', 'Site reports')
@section('content')
<div class="page-head"><div><h1>Site reports</h1><p>The site team reports each day, week and month. The project manager reviews and sends it to the Overall Manager.</p></div>
    @can('create-site-report')<div class="actions">
        <a class="btn" href="{{ route('site-reports.create', array_filter(['type' => 'daily', 'project_id' => $list->projectId()])) }}"><i class="fas fa-plus"></i> Daily report</a>
        <a class="btn secondary" href="{{ route('site-reports.create', array_filter(['type' => 'weekly', 'project_id' => $list->projectId()])) }}">Weekly</a>
        <a class="btn secondary" href="{{ route('site-reports.create', array_filter(['type' => 'monthly', 'project_id' => $list->projectId()])) }}">Monthly</a>
    </div>@endcan</div>
<x-stats :cards="[
    ['With the project manager', (int) ($counts['submitted'] ?? 0), 'fa-hourglass-half', 'gold', route('site-reports.index', ['status' => 'submitted'])],
    ['Returned to the site team', (int) ($counts['returned'] ?? 0), 'fa-rotate-left', 'bad', route('site-reports.index', ['status' => 'returned'])],
    ['Accepted, not sent on', (int) ($counts['accepted'] ?? 0), 'fa-circle-check', 'navy', route('site-reports.index', ['status' => 'accepted'])],
    ['Sent to the Overall Manager', (int) ($counts['sent'] ?? 0), 'fa-paper-plane', '', route('site-reports.index', ['status' => 'sent'])],
]" />
<x-list-filters :list="$list">
    <div><label for="f_type">Type</label><select id="f_type" name="type"><option value="">All types</option>@foreach(\App\Models\SiteReport::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label for="f_status">Status</label><select id="f_status" name="status"><option value="">All statuses</option>@foreach(\App\Models\SiteReport::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select></div>
</x-list-filters>
<div class="card table-wrap">
    <table class="data-table stack-dense">
        <thead><tr><th>Report</th><th>Type</th><th>Period</th><th>Project</th><th>Started by</th><th class="num">Photos</th><th>Work done</th><th>Status</th></tr></thead>
        <tbody>@forelse($reports as $r)
            <tr>
                <td class="nowrap"><a href="{{ route('site-reports.show', $r) }}"><strong>{{ $r->report_no }}</strong></a></td>
                <td>{{ $r->typeLabel() }}</td>
                <td class="nowrap">{{ $r->periodLabel() }}</td>
                <td>{{ $r->project->code }}</td>
                <td>{{ $r->author->name }}</td>
                <td class="num">{{ $r->photos_count }}</td>
                <td class="muted">{{ \Illuminate\Support\Str::limit($r->work_done, 60) ?: '-' }}</td>
                <td><span class="badge {{ $r->tone() }}">{{ $r->statusLabel() }}</span></td>
            </tr>
        @empty <tr><td colspan="8" class="empty">No site reports{{ $list->isFiltered() ? ' match these filters' : ' yet' }}.</td></tr> @endforelse</tbody>
    </table>
</div>
<div class="pagination">{{ $reports->links() }}</div>
@endsection
