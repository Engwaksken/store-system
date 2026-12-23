@extends('layouts.app')
@section('title', $project->code)
@section('content')
<div class="page-head"><div><x-back-link :href="route('projects.index')">Projects</x-back-link><h1>{{ $project->code }} · {{ $project->name }}</h1><p>{{ $project->client }} @if($project->location) · {{ $project->location }} @endif</p></div>
    <div class="actions">
        @can('create-request')<a class="btn" data-modal href="{{ route('requests.create', ['project_id' => $project->id]) }}"><i class="fas fa-plus"></i> Request materials</a>@endcan
        @can('view-site-reports')<a class="btn secondary" href="{{ route('site-reports.index', ['project_id' => $project->id]) }}"><i class="fas fa-clipboard-user"></i> Site reports</a>@endcan
        @can('view-project-finance', $project)<a class="btn secondary" href="{{ route('projects.controls', $project) }}">Budget, BOQ &amp; milestones</a>@endcan
        @can('manage-projects')<a class="btn secondary" data-modal href="{{ route('projects.edit', $project) }}"><i class="fas fa-pen"></i> Edit</a>@endcan
    </div></div>

@if($cost)
<x-stats :cards="[
    ['Budget', ugx($cost->budget), 'fa-wallet', 'navy', route('projects.controls', $project)],
    ['Materials (net of returns)', ugx($cost->materials), 'fa-cubes', '', route('issues.index', ['project_id' => $project->id])],
    ['Cash expenses', ugx($cost->expenses), 'fa-money-bill-wave', 'gold', Gate::allows('view-expenses') ? route('expenses.index', ['project_id' => $project->id]) : '#recent-expenses'],
    ['Remaining', ugx($cost->remaining), 'fa-piggy-bank', bccomp($cost->remaining, '0', 2) < 0 ? 'bad' : '', route('projects.controls', $project)],
]" />
@if(bccomp($cost->committed, '0', 2) > 0 || $cost->flag !== 'ok')
<div @class(['alert', 'warn' => $cost->flag !== 'over', 'bad' => $cost->flag === 'over'])>Committed (open POs + approved claims): <strong>{{ ugx($cost->committed) }}</strong> {{ currency() }} ·
    actual + committed = {{ ugx($cost->exposure) }} {{ currency() }}{{ $cost->exposure_pct !== null ? ' ('.$cost->exposure_pct.'% of budget)' : '' }}.
    @if($cost->flag === 'over') <strong>Over budget.</strong> @elseif($cost->flag === 'warn') Approaching the budget. @endif</div>
@endif
<p class="hint" style="margin-top:-.75rem">Materials are valued at average cost when issued; returns to store are credited at the same cost. Store purchases count only when issued to this project, so nothing is counted twice.</p>
@else
<x-stats :cards="[
    ['Status', ucfirst($project->status), 'fa-signal', 'navy'],
    ['Recent requests', number_format($requests->count()), 'fa-clipboard-list', '', '#material-requests'],
    ['Issue vouchers', number_format($issues->count()), 'fa-dolly', 'gold', '#issue-vouchers'],
    ['Team', number_format($project->members->count()), 'fa-users', '', '#team'],
]" />
@endif

<x-tabs id="project-show">
    <x-tab title="Overview" icon="fa-circle-info" name="overview">
        <dl class="meta">
            <dt>Status</dt><dd><span class="badge {{ $project->tone() }}">{{ $project->statusLabel() }}</span></dd>
            <dt>Manager</dt><dd>{{ $project->manager?->name ?? '- not assigned -' }}</dd>
            <dt>Dates</dt><dd>@if($project->start_date || $project->end_date){{ $project->start_date?->format('d M Y') ?? 'no start date' }} <i class="fas fa-arrow-right"></i> {{ $project->end_date?->format('d M Y') ?? 'no end date' }}@else Not set @endif</dd>
            <dt>Description</dt><dd>{{ $project->description ?: '-' }}</dd>
        </dl>
    </x-tab>
    <x-tab title="Team" icon="fa-users" :count="$project->members->count()" name="team">
        @forelse($project->members as $m)<div>{{ $m->name }} <small class="muted">{{ $m->role->label() }}</small></div>@empty<p class="muted">No staff assigned.</p>@endforelse
    </x-tab>
    <x-tab title="Material requests" icon="fa-clipboard-list" :count="$requests->count()" name="requests">
        <div class="table-wrap"><table>
            <thead><tr><th>Request</th><th>Requester</th><th>Purpose</th><th>Status</th><th>Created</th></tr></thead>
            <tbody>@forelse($requests as $r)<tr><td><a href="{{ route('requests.show', $r) }}">{{ $r->request_no }}</a></td><td>{{ $r->requester->name }}</td><td>{{ \Illuminate\Support\Str::limit($r->purpose, 60) }}</td><td>@include('partials.status', ['status' => $r->status])</td><td>{{ $r->created_at->format('d M Y') }}</td></tr>
            @empty<tr><td colspan="5" class="empty">No requests visible to you.</td></tr>@endforelse</tbody>
        </table></div>
    </x-tab>
    <x-tab title="Issue vouchers" icon="fa-dolly" :count="$issues->count()" name="issues">
        @if($issues->isNotEmpty())
        <div class="table-wrap"><table>
            <thead><tr><th>Voucher</th><th>Date</th><th>Recipient</th>@if($cost)<th class="num">Value ({{ currency() }})</th>@endif</tr></thead>
            <tbody>@foreach($issues as $i)<tr><td><a href="{{ route('issues.show', $i) }}">{{ $i->issue_no }}</a></td><td>{{ local_time($i->issued_at) }}</td><td>{{ $i->recipient_name }}</td>@if($cost)<td class="num">{{ ugx($i->total_value) }}</td>@endif</tr>@endforeach</tbody>
        </table></div>
        @endif
    </x-tab>
    <x-tab title="Recent expenses" icon="fa-receipt" :count="$expenses->count()" name="expenses">
        @if($cost)
        <div class="table-wrap"><table>
            <thead><tr><th>Date</th><th>Category</th><th>Description</th><th class="num">Amount ({{ currency() }})</th></tr></thead>
            <tbody>@forelse($expenses as $e)<tr><td>{{ $e->incurred_on->format('d M Y') }}</td><td>{{ $e->category->name }}</td><td>{{ $e->description }}</td><td class="num">{{ ugx($e->amount) }}</td></tr>
            @empty<tr><td colspan="4" class="empty">No expenses recorded.</td></tr>@endforelse</tbody>
        </table></div>
        @endif
    </x-tab>
</x-tabs>
@endsection
