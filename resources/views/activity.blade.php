@extends('layouts.app')
@section('title', 'Activity log')
@section('content')
<div class="page-head"><div><h1>Activity log</h1><p>Append-only and hash-chained: any edit or deletion is detected by the daily integrity check.@if($oldest) Oldest entry: {{ \Illuminate\Support\Carbon::parse($oldest)->format('d M Y') }}.@endif</p></div>
    <div class="actions">@can('delete-records')<button type="button" class="btn secondary" data-modal-target="#activity-prune"><i class="fas fa-broom"></i> Clear old entries</button>@endcan<a class="btn secondary" href="{{ $list->exportUrl('xlsx') }}" title="Download the filtered log (all columns, incl. hash) as Excel"><i class="fas fa-file-excel"></i> Excel</a></div></div>
<x-stats :cards="[
    ['Log entries', number_format($stats['total']), 'fa-clock-rotate-left', 'navy', route('activity.index')],
    ['Today', number_format($stats['today']), 'fa-calendar-day', '', route('activity.index', ['period' => 'today'])],
    ['Last 7 days', number_format($stats['week']), 'fa-calendar-week', 'gold', route('activity.index', ['period' => 'last_7'])],
    ['Active users (7 days)', $stats['users'], 'fa-users', '', route('activity.index', ['period' => 'last_7'])],
]" />
<x-list-filters :list="$list">
    <div><label for="f_action">Action starts with</label><input id="f_action" type="search" name="action" value="{{ request('action') }}" placeholder="e.g. po. or stock."></div>
    <div><label for="f_user">User</label><select id="f_user" name="user_id"><option value="">All users</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected(request()->integer('user_id') === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
</x-list-filters>
<div class="card table-wrap"><table>
    <thead><tr><th>When</th><th>User</th><th>Action</th><th>Description</th><th>IP</th></tr></thead>
    <tbody>@forelse($logs as $l)
        <tr><td class="nowrap">{{ local_time($l->created_at, 'Y-m-d H:i:s') }}</td><td>{{ $l->user?->name ?? 'system' }}</td><td><code>{{ $l->action }}</code></td><td>{{ $l->description }}</td><td>{{ $l->ip_address }}</td></tr>
    @empty <tr><td colspan="5" class="empty">No activity{{ $list->isFiltered() ? ' matches these filters' : '' }}.</td></tr> @endforelse</tbody>
</table></div>
<div class="pagination">{{ $logs->links() }}</div>
@can('delete-records')
<template id="activity-prune" data-title="Clear old activity log entries">
    <form method="POST" action="{{ route('activity.prune') }}">@csrf
        <p class="muted" style="margin-top:0">Removes every entry older than the period chosen, oldest first. The integrity check keeps covering the
            rest, and the clearing itself is logged (who, when, how many). Download the log to Excel first if you need to keep a copy. This cannot be undone.</p>
        <div class="field"><label for="prune_months">Clear entries older than</label>
            <select id="prune_months" name="months" required>@foreach(\App\Services\AuditPrune::MONTHS as $m)<option value="{{ $m }}" @selected($m === 12)>{{ $m === 1 ? '1 month' : $m.' months' }} (before {{ now()->subMonthsNoOverflow($m)->format('d M Y') }})</option>@endforeach</select></div>
        <div class="actions"><button class="btn danger" data-confirm="Permanently clear these log entries?" data-confirm-ok="Yes, clear"><i class="fas fa-broom"></i> Clear</button></div>
    </form>
</template>
@endcan
@endsection
