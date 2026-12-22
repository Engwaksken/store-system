@extends('pdf.layout')
@section('title', $report->report_no)
@section('doc-head')<h1>{{ mb_strtoupper($report->typeLabel()) }} SITE REPORT</h1><strong>{{ $report->report_no }}</strong><br>{{ $report->periodLabel() }}@endsection
@section('body')
<table class="meta">
    <tr><td class="k">Project</td><td>{{ $report->project->code }} · {{ $report->project->name }}</td></tr>
    <tr><td class="k">Location</td><td>{{ $report->project->location ?: '-' }}</td></tr>
    <tr><td class="k">Project manager</td><td>{{ $report->project->manager?->name ?? '-' }}</td></tr>
    <tr><td class="k">Status</td><td>{{ $report->statusLabel() }}</td></tr>
    <tr><td class="k">Submitted by</td><td>{{ $report->submitter ? $report->submitter->name.', '.local_time($report->submitted_at) : 'Not submitted yet' }}</td></tr>
    <tr><td class="k">Workers on site</td><td>{{ $report->workers ?? '-' }}</td></tr>
    <tr><td class="k">Weather</td><td>{{ $report->weather ?: '-' }}</td></tr>
    @unless($report->isDaily())<tr><td class="k">Daily reports</td><td>{{ $dailies->count() }} of {{ (int) $report->period_start->diffInDays($report->period_end) + 1 }} days{{ $dailies->isNotEmpty() ? ': '.$dailies->map(fn ($d) => $d->period_start->format('j M'))->implode(', ') : '' }}</td></tr>@endunless
</table>
@if($report->manager_summary)<h2 style="margin-top:12px">Project manager's summary</h2><div class="note">{!! nl2br(e($report->manager_summary)) !!}</div>@endif
@foreach(\App\Models\SiteReport::SECTIONS as $field => $label)
    @if($report->{$field})<h2 style="margin-top:12px">{{ $label }}</h2><div>{!! nl2br(e($report->{$field})) !!}</div>@endif
@endforeach
@if($rows->isNotEmpty())
<h2 style="margin-top:14px">Materials used and balance on site</h2>
<table class="grid">
    <thead><tr><th>Material</th><th>Unit</th><th class="num">Before</th><th class="num">Received</th><th class="num">Returned</th><th class="num">Used</th><th class="num">Counted</th><th class="num">Difference</th><th class="num">Balance</th></tr></thead>
    <tbody>@foreach($rows as $r)<tr><td>{{ $r->item->name }}@if($r->note)<br><span class="muted">{{ $r->note }}</span>@endif</td><td>{{ $r->item->unit->abbreviation }}</td>
        <td class="num">{{ qty($r->opening) }}</td><td class="num">{{ qty($r->received) }}</td><td class="num">{{ qty($r->returned) }}</td><td class="num">{{ qty($r->used) }}</td>
        <td class="num">{{ $r->counted === null ? '-' : qty($r->counted) }}</td><td class="num">{{ bccomp($r->difference, '0', 3) === 0 ? '-' : qty($r->difference) }}</td><td class="num"><strong>{{ qty($r->balance) }}</strong></td></tr>@endforeach</tbody>
</table>
@endif
@if($photos->isNotEmpty() || $morePhotos > 0)
<h2 style="margin-top:14px">Photos</h2>
<table style="width:100%">@foreach($photos->chunk(3) as $row)<tr>@foreach($row as $p)
    <td style="width:33%; padding:4px; vertical-align:top; page-break-inside:avoid"><img src="{{ $p->data }}" alt="" style="max-width:165px; max-height:150px"><br><span class="muted" style="font-size:7.5pt">{{ $p->photo->kindLabel() }}{{ $p->photo->caption ? ': '.$p->photo->caption : '' }}<br>{{ local_time($p->photo->created_at) }}</span></td>
@endforeach</tr>@endforeach</table>
@if($morePhotos > 0)<p class="muted">{{ $morePhotos }} more photo(s) can be seen in the system.</p>@endif
@endif
<table class="sign"><tr><td>Site team</td><td>Project manager</td><td>Date</td></tr></table>
@endsection
