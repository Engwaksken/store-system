@extends('layouts.app')
@section('title', $report->report_no)
@section('content')
@php
    $photos = $report->photos->concat($dailies->flatMap->photos);
    $days = $report->isDaily() ? 0 : (int) $report->period_start->diffInDays($report->period_end) + 1;
    $gaps = $rows->filter(fn ($r) => bccomp($r->difference, '0', 3) !== 0 || bccomp($r->balance, '0', 3) < 0)->count();
    $icons = ['work_done' => 'fa-trowel-bricks', 'successes' => 'fa-circle-check', 'challenges' => 'fa-triangle-exclamation', 'next_plan' => 'fa-calendar-day'];
    $canReview = Gate::allows('review-site-report', $report);
    $canSend = Gate::allows('send-site-report', $report);
@endphp
<div class="page-head"><div><x-back-link :href="route('site-reports.index')">Site reports</x-back-link>
    <h1>{{ $report->typeLabel() }} report {{ $report->report_no }} <span class="badge {{ $report->tone() }}">{{ $report->statusLabel() }}</span></h1>
    <p>{{ $report->project->code }} · {{ $report->project->name }} · <strong>{{ $report->periodLabel() }}</strong></p></div>
    <div class="actions">
        @can('edit-site-report', $report)<a class="btn" href="{{ route('site-reports.edit', $report) }}"><i class="fas fa-pen"></i> {{ $report->status === 'returned' ? 'Correct and resubmit' : 'Continue and submit' }}</a>@endcan
        <a class="btn secondary" href="{{ route('site-reports.pdf', $report) }}"><i class="fas fa-file-pdf"></i> PDF</a>
        @can('delete-site-report', $report)<form method="POST" action="{{ route('site-reports.destroy', $report) }}" class="inline-form">@csrf @method('DELETE')
            <button class="btn danger" data-confirm="Delete draft {{ $report->report_no }} and its photos? This cannot be undone." data-confirm-ok="Yes, delete"><i class="fas fa-trash-can"></i> Delete draft</button></form>@endcan
    </div></div>

<x-steps :steps="$report->progress()" label="Progress of this report" />

<x-stats :cards="[
    ['Workers on site', $report->workers ?? '-', 'fa-people-group', 'navy', '#report'],
    ['Materials used', $rows->filter(fn ($r) => bccomp($r->used, '0', 3) > 0)->count(), 'fa-cubes', '', '#materials'],
    ['Balance differences', $gaps, 'fa-scale-unbalanced', $gaps ? 'bad' : '', '#materials'],
    $report->isDaily() ? ['Photos', $photos->count(), 'fa-camera', 'gold', '#photos'] : ['Days reported', $dailies->count().' of '.$days, 'fa-calendar-check', 'gold', '#dailies'],
]" />

@if($report->review_comment)<div class="alert {{ $report->status === 'returned' ? 'bad' : 'warn' }}"><strong>{{ $report->reviewer?->name }}:</strong> {{ $report->review_comment }}</div>@endif
@if($report->manager_summary)<div class="card"><div class="card-head"><span class="card-icon"><i class="fas fa-user-tie" aria-hidden="true"></i></span><h2>Project manager's summary</h2></div><p style="white-space:pre-line;margin:0">{{ $report->manager_summary }}</p></div>@endif

@if($canReview || $canSend)
<div class="card">
    <div class="card-head"><span class="card-icon"><i class="fas {{ $canReview ? 'fa-clipboard-check' : 'fa-paper-plane' }}" aria-hidden="true"></i></span><h2>{{ $canReview ? 'Review this report' : 'Send to the Overall Manager' }}</h2></div>
    @if($canSend)
    <form method="POST" action="{{ route('site-reports.send', $report) }}">@csrf
        <input type="hidden" name="seen_at" value="{{ $report->updated_at?->toIso8601String() }}">
        <div class="field"><label for="manager_summary">Your summary for the Overall Manager <span class="muted">(optional)</span></label><textarea id="manager_summary" name="manager_summary" rows="3" maxlength="5000">{{ old('manager_summary') }}</textarea></div>
        <button class="btn"><i class="fas fa-paper-plane"></i> {{ $canReview ? 'Accept and send to the Overall Manager' : 'Send to the Overall Manager' }}</button>
    </form>
    @endif
    @if($canReview)
    <form method="POST" action="{{ route('site-reports.review', $report) }}" @if($canSend) style="margin-top:1.25rem" @endif>@csrf
        <input type="hidden" name="seen_at" value="{{ $report->updated_at?->toIso8601String() }}">
        <div class="field"><label for="comment">Comment to the site team (required to return)</label><input id="comment" type="text" name="comment" maxlength="1000" value="{{ old('comment') }}">@error('comment')<span class="error">{{ $message }}</span>@enderror</div>
        <div class="actions"><button class="btn secondary" name="decision" value="accepted"><i class="fas fa-check"></i> Accept {{ $canSend ? 'only' : '' }}</button>
            <button class="btn danger" name="decision" value="returned"><i class="fas fa-rotate-left"></i> Return for correction</button></div>
    </form>
    @endif
</div>
@endif

<x-tabs id="site-report-show">
    <x-tab title="Report" icon="fa-clipboard-user" name="report">
        <div class="parts">
            @foreach(\App\Models\SiteReport::SECTIONS as $field => $label)<section class="part"><h3><i class="fas {{ $icons[$field] ?? 'fa-pen' }}" aria-hidden="true"></i> {{ $label }}</h3><p>{{ $report->{$field} ?: '-' }}</p></section>@endforeach
        </div>
        <dl class="meta">
            <dt>Weather</dt><dd>{{ $report->weather ?: '-' }}</dd>
            <dt>Started by</dt><dd>{{ $report->author->name }}</dd>
            @if($report->submitted_at)<dt>Submitted</dt><dd>{{ $report->submitter?->name }}, {{ local_time($report->submitted_at) }}</dd>@endif
            @if($report->reviewed_at)<dt>Reviewed</dt><dd>{{ $report->reviewer?->name }}, {{ local_time($report->reviewed_at) }}</dd>@endif
            @if($report->sent_at)<dt>Sent to the Overall Manager</dt><dd>{{ $report->sender?->name }}, {{ local_time($report->sent_at) }}</dd>@endif
        </dl>
    </x-tab>
    <x-tab title="Materials and balance" icon="fa-cubes" :count="$rows->count()" name="materials">
        @if($rows->isEmpty())<p class="empty">No materials on site in this period.</p>@else
        @include('partials.material-legend')
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>Material</th><th class="num">Before</th><th class="num">Received</th><th class="num">Returned</th><th class="num">Used</th><th class="num">Should be left</th><th class="num">Counted</th><th class="num">Difference</th><th class="num">Balance</th>@if($report->isDaily())<th>Note</th>@endif</tr></thead>
            <tbody>@foreach($rows as $r)
                @php($gap = bccomp($r->difference, '0', 3))
                <tr><td><strong>{{ $r->item->name }}</strong> <small class="muted">{{ $r->item->unit->abbreviation }}</small>
                        <x-material-bar :available="bcsub(bcadd($r->opening, $r->received, 3), $r->returned, 3)" :used="$r->used" :left="$r->balance" /></td>
                    <td class="num">{{ qty($r->opening) }}</td><td class="num">{{ qty($r->received) }}</td><td class="num">{{ qty($r->returned) }}</td><td class="num"><strong>{{ qty($r->used) }}</strong></td>
                    <td class="num">{{ qty($r->expected) }}</td><td class="num">{{ $r->counted === null ? '-' : qty($r->counted) }}</td>
                    <td class="num">@if($gap)<span class="badge {{ $gap < 0 ? 'rejected' : 'pending' }}">{{ $gap > 0 ? '+' : '' }}{{ qty($r->difference) }}</span>@else - @endif</td>
                    <td class="num"><strong @class(['text-bad' => bccomp($r->balance, '0', 3) < 0])>{{ qty($r->balance) }}</strong></td>
                    @if($report->isDaily())<td>{{ $r->note }}</td>@endif</tr>
            @endforeach</tbody>
        </table></div>
        <p class="hint">Received comes from issue vouchers and returned from store returns. A count replaces the calculated balance from that day on.</p>
        @endif
    </x-tab>
    <x-tab title="Photos" icon="fa-camera" :count="$photos->count()" name="photos">
        @if($photos->isEmpty())<p class="empty">No photos.</p>@else
        @include('partials.photo-grid', ['photos' => $photos])
        @endif
    </x-tab>
    @unless($report->isDaily())
    <x-tab title="Daily reports" icon="fa-calendar-check" :count="$dailies->count()" name="dailies">
        <div class="table-wrap"><table>
            <thead><tr><th>Day</th><th>Report</th><th>By</th><th class="num">Workers</th><th>Challenges</th><th>Status</th></tr></thead>
            <tbody>@forelse($dailies as $d)<tr><td class="nowrap">{{ $d->period_start->format('D j M') }}</td><td><a href="{{ route('site-reports.show', $d) }}">{{ $d->report_no }}</a></td><td>{{ $d->author->name }}</td><td class="num">{{ $d->workers ?? '-' }}</td><td>{{ \Illuminate\Support\Str::limit($d->challenges, 80) ?: '-' }}</td><td><span class="badge {{ $d->tone() }}">{{ $d->statusLabel() }}</span></td></tr>
            @empty<tr><td colspan="6" class="empty">No daily report was submitted in this period.</td></tr>@endforelse</tbody>
        </table></div>
    </x-tab>
    @endunless
</x-tabs>
@endsection
