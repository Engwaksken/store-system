@extends('layouts.app')
@section('content')
@php
    $u = auth()->user();
    $canApprove = Gate::allows('approve-any');
    $toIssue = ($statusCounts['overall_approved'] ?? 0) + ($statusCounts['partially_issued'] ?? 0);
    // Work waiting for this person: [label, count, icon, url]. Only lines with a count are shown.
    $todo = collect([
        ['Material requests to decide', $awaitingMe->count(), 'fa-stamp', route('approvals.index')],
        ['Requests ready to issue', $readyToIssue->count(), 'fa-dolly', route('issues.index')],
    ])->concat($queues->map(fn ($q) => [$q[0], $q[2], match (true) {
        str_contains($q[0], 'receive') => 'fa-truck-ramp-box',
        str_contains($q[0], 'pay') => 'fa-money-bill-wave',
        str_contains($q[0], 'count') => 'fa-clipboard-check',
        str_contains($q[0], 'Claim') || str_contains($q[0], 'claim') => 'fa-receipt',
        str_contains($q[0], 'exception') => 'fa-triangle-exclamation',
        default => 'fa-file-signature',
    }, $q[1]]))->filter(fn ($t) => $t[1] > 0)->values();
@endphp
<div class="page-head hero">
    @include('partials.skyline')
    <div><h1>Hello, {{ \Illuminate\Support\Str::before($u->name, ' ') }}</h1><p>{{ now()->format('l, j F Y') }}</p></div>
    <div class="actions">
        @can('create-request')<a class="btn" data-modal href="{{ route('requests.create') }}"><i class="fas fa-plus"></i> Material request</a>@endcan
        @can('record-expense')<a class="btn secondary" data-modal href="{{ route('expenses.create') }}"><i class="fas fa-plus"></i> Expense</a>@endcan
        @can('manage-stock')<a @class(['btn', 'secondary' => Gate::allows('create-request')]) data-modal href="{{ route('receipts.create') }}"><i class="fas fa-plus"></i> Stock receipt</a>@endcan
    </div>
</div>

<section class="todo" aria-labelledby="todo-title">
    <h2 id="todo-title">{{ $todo->isNotEmpty() ? 'Waiting for you' : 'You are all caught up' }}</h2>
    @if($todo->isNotEmpty())
    <ul class="todo-list">
        @foreach($todo as [$label, $count, $icon, $url])
        <li><a class="todo-item" href="{{ $url }}"><span class="todo-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><span class="todo-label">{{ $label }}</span><strong class="todo-count">{{ $count }}</strong><i class="fas fa-chevron-right todo-go" aria-hidden="true"></i></a></li>
        @endforeach
    </ul>
    @else
    <p class="todo-clear"><i class="fas fa-circle-check" aria-hidden="true"></i> Nothing needs your action right now. New work appears here and in your notifications.</p>
    @endif
</section>

<h2 class="section-title">At a glance</h2>
<x-stats :cards="[
    ['Active projects', $projects->count(), 'fa-diagram-project', 'navy', route('projects.index', ['status' => 'active'])],
    ['Ready to issue', $toIssue, 'fa-dolly', '', route('issues.index').'#ready-to-issue'],
    ['Low-stock items', $lowStock->count(), 'fa-triangle-exclamation', 'gold', route('items.index', ['low' => 1])],
    ['Out-of-stock items', $outOfStock->count(), 'fa-box-open', 'bad', route('items.index', ['out' => 1])],
]" />
<x-stats :cards="[
    ['Issue vouchers this month', number_format($issued['vouchers_month']), 'fa-file-lines', 'navy', route('issues.index', ['period' => 'this_month'])],
    ['Items issued this month', number_format($issued['items_month']), 'fa-dolly', '', route('issues.index', ['period' => 'this_month'])],
    ['Vouchers not acknowledged', number_format($issued['unacknowledged']), 'fa-signature', $issued['unacknowledged'] ? 'gold' : '', route('issues.index', ['ack' => 'pending'])],
]" />

{{-- Work that needs action --}}
<x-tabs id="dashboard-work">
    @if($canApprove || $awaitingMe->isNotEmpty())
    <x-tab title="Waiting for your decision" icon="fa-stamp" name="decisions" :count="$awaitingMe->count()">
        @if($awaitingMe->isNotEmpty())
        <div class="table-wrap"><table>
            <thead><tr><th>Request</th><th>Project</th><th>Requester</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
            <tbody>@foreach($awaitingMe as $r)
                <tr><td>{{ $r->request_no }}</td><td>{{ $r->project->code }}</td><td>{{ $r->requester->name }}</td><td>@include('partials.status', ['status' => $r->status])</td>
                    <td>{{ $r->submitted_at?->diffForHumans() }}</td><td class="right"><a class="btn small" href="{{ route('requests.show', $r) }}"><i class="fas fa-eye"></i> Review</a></td></tr>
            @endforeach</tbody>
        </table></div>
        @else <p class="empty"><i class="fas fa-circle-check text-ok"></i> Nothing is waiting for your decision.</p> @endif
    </x-tab>
    @endif
    @if($readyToIssue->isNotEmpty() || Gate::allows('issue-stock'))
    <x-tab title="Ready to issue" icon="fa-dolly" name="issue" :count="$readyToIssue->count()">
        @if($readyToIssue->isNotEmpty())
        <div class="table-wrap"><table>
            <thead><tr><th>Request</th><th>Project</th><th>Status</th><th></th></tr></thead>
            <tbody>@foreach($readyToIssue as $r)
                <tr><td>{{ $r->request_no }}</td><td>{{ $r->project->code }}</td><td>@include('partials.status', ['status' => $r->status])</td>
                    <td class="right"><a class="btn small" data-modal href="{{ route('issues.create', $r) }}"><i class="fas fa-dolly"></i> Issue</a></td></tr>
            @endforeach</tbody>
        </table></div>
        @else <p class="empty">No approved requests are waiting to be issued.</p> @endif
    </x-tab>
    @endif
    <x-tab title="Low stock" icon="fa-triangle-exclamation" name="low-stock" :count="$lowStock->count()">
        @if($lowStock->isNotEmpty())
        <div class="table-wrap"><table>
            <thead><tr><th>Item</th><th class="num">On hand</th><th class="num">Minimum</th><th>Unit</th></tr></thead>
            <tbody>@foreach($lowStock->take(15) as $i)
                <tr class="low"><td><a href="{{ route('items.show', $i) }}">{{ $i->name }}</a></td><td class="num"><strong>{{ qty($i->onHand()) }}</strong></td><td class="num">{{ qty($i->min_level) }}</td><td>{{ $i->unit->abbreviation }}</td></tr>
            @endforeach</tbody>
        </table></div>
        @if($lowStock->count() > 15)<p><a href="{{ route('items.index', ['low' => 1]) }}">See all {{ $lowStock->count() }} low-stock items <i class="fas fa-arrow-right"></i></a></p>@endif
        @else <p class="empty"><i class="fas fa-circle-check text-ok"></i> No items below minimum level.</p> @endif
    </x-tab>
    <x-tab title="Out of stock" icon="fa-box-open" name="out-of-stock" :count="$outOfStock->count()">
        @if($outOfStock->isNotEmpty())
        <div class="table-wrap"><table>
            <thead><tr><th>Item</th><th class="num">On hand</th><th>Unit</th></tr></thead>
            <tbody>@foreach($outOfStock->take(15) as $i)
                <tr class="low"><td><a href="{{ route('items.show', $i) }}">{{ $i->name }}</a></td><td class="num"><strong>{{ qty($i->onHand()) }}</strong></td><td>{{ $i->unit->abbreviation }}</td></tr>
            @endforeach</tbody>
        </table></div>
        @if($outOfStock->count() > 15)<p><a href="{{ route('items.index', ['out' => 1]) }}">See all {{ $outOfStock->count() }} out-of-stock items <i class="fas fa-arrow-right"></i></a></p>@endif
        @else <p class="empty"><i class="fas fa-circle-check text-ok"></i> No items are out of stock.</p> @endif
    </x-tab>
    <x-tab title="My recent requests" icon="fa-list-check" name="my-requests" :count="$myRequests->count()">
        @if($myRequests->isNotEmpty())
        <div class="table-wrap"><table>
            <thead><tr><th>Request</th><th>Project</th><th>Status</th></tr></thead>
            <tbody>@foreach($myRequests as $r)
                <tr><td><a href="{{ route('requests.show', $r) }}">{{ $r->request_no }}</a></td><td>{{ $r->project->code }}</td><td>@include('partials.status', ['status' => $r->status])</td></tr>
            @endforeach</tbody>
        </table></div>
        @else <p class="empty">You have not raised any requests.</p> @endif
    </x-tab>
    @if($recentIssues->isNotEmpty())
    <x-tab title="Recent issues" icon="fa-file-lines" name="recent-issues" :count="$recentIssues->count()">
        <div class="table-wrap"><table>
            <thead><tr><th>Voucher</th><th>Project</th><th>Issued</th></tr></thead>
            <tbody>@foreach($recentIssues as $i)
                <tr><td><a href="{{ route('issues.show', $i) }}">{{ $i->issue_no }}</a></td><td>{{ $i->project->code }}</td><td class="muted">{{ local_time($i->issued_at) }}</td></tr>
            @endforeach</tbody>
        </table></div>
    </x-tab>
    @endif
</x-tabs>

{{-- Money and stock overview (finance roles) --}}
@if($costRows->isNotEmpty() || $monthlyChart || $finance || $storeValues->isNotEmpty())
<x-tabs id="dashboard-finance">
    @if($costRows->isNotEmpty())
    <x-tab title="Budget vs cost" icon="fa-scale-balanced" name="budget">
        @if($budgetChart && $budgetChart['rows'])@include('partials.charts.budget', ['chart' => $budgetChart])@endif
        <p class="hint" style="margin-top:0">Actual = materials issued + cash expenses; committed = open POs + approved claims.</p>
        <div class="table-wrap"><table>
            <thead><tr><th>Project</th><th class="num">Budget</th><th class="num">Materials</th><th class="num">Expenses</th><th class="num">Committed</th><th class="num">Uncommitted</th><th>Actual + committed</th></tr></thead>
            <tbody>@foreach($costRows as $c)
                <tr><td><a href="{{ route('projects.show', $c->project) }}">{{ $c->project->code }}</a> {{ $c->project->name }}</td>
                    <td class="num">{{ ugx($c->budget) }}</td><td class="num">{{ ugx($c->materials) }}</td><td class="num">{{ ugx($c->expenses) }}</td>
                    <td class="num">{{ ugx($c->committed) }}</td><td class="num">{{ ugx($c->uncommitted) }}</td>
                    <td>@if($c->exposure_pct !== null)<div @class(['bar', 'over' => $c->flag === 'over'])><span style="width:{{ min(100, $c->exposure_pct) }}%"></span></div><small>{{ $c->exposure_pct }}%</small>@endif
                        @if($c->flag === 'over')<span class="badge rejected">Over budget</span>@elseif($c->flag === 'warn')<span class="badge pending">Near budget</span>@endif</td></tr>
            @endforeach</tbody>
        </table></div>
    </x-tab>
    @endif
    @if($monthlyChart)
    <x-tab title="Monthly spending" icon="fa-chart-column" name="monthly">
        @include('partials.charts.monthly', ['chart' => $monthlyChart])
    </x-tab>
    @endif
    @if($finance)
    <x-tab title="Purchasing & payables" icon="fa-file-invoice-dollar" name="payables">
        <dl class="meta">
            <dt>Open purchase orders (not yet received)</dt><dd><strong>{{ ugx($finance->openPo) }}</strong> {{ currency() }}</dd>
            <dt>Unpaid supplier invoices</dt><dd><a href="{{ route('invoices.index', ['payment_status' => 'unpaid']) }}">{{ $finance->unpaidCount }}</a> · {{ ugx($finance->unpaid) }} {{ currency() }}</dd>
            <dt>Overdue</dt><dd>@if($finance->overdueCount)<span class="badge rejected">{{ $finance->overdueCount }}</span> {{ ugx($finance->overdue) }} {{ currency() }} @else none @endif</dd>
        </dl>
    </x-tab>
    @endif
    @if($storeValues->isNotEmpty())
    <x-tab title="Stock value by store" icon="fa-warehouse" name="stock-value">
        <div class="table-wrap"><table style="max-width:640px">
            <thead><tr><th>Store</th><th class="num">Value ({{ currency() }}, average cost)</th></tr></thead>
            <tbody>@foreach($storeValues as $s)<tr><td><a href="{{ route('stores.show', $s->id) }}">{{ $s->code }}</a> {{ $s->name }}</td><td class="num">{{ ugx($s->value) }}</td></tr>@endforeach</tbody>
            <tfoot><tr><td>Total</td><td class="num">{{ ugx($storeValues->sum('value')) }}</td></tr></tfoot></table></div>
    </x-tab>
    @endif
</x-tabs>
@endif
@endsection
