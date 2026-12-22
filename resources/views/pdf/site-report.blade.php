@extends('pdf.layout')
@section('title', $report->report_no)
@section('doc-head')<h1>{{ mb_strtoupper($report->typeLabel()) }} SITE REPORT</h1><strong>{{ $report->report_no }}</strong><br>{{ $report->periodLabel() }}@endsection
@section('body')
{{-- Tables and plain boxes only: the PDF library has no flexbox or grid. --}}
<style>
    .way { width: 100%; border-collapse: separate; border-spacing: 3px 0; margin: 0 -3px 10px; }
    .way td { width: 25%; padding: 5px 6px; border-top: 4px solid #0F766E; background: #EDF5F4; font-size: 8pt; vertical-align: top; }
    .way td.next { border-top-color: #D1D5DB; background: #F6F7F9; color: #6b7280; } .way td.back { border-top-color: #B42318; background: #FDECEA; }
    .way strong { font-size: 9pt; }
    .part { border-left: 3px solid #C3CDD9; padding: 1px 0 1px 9px; margin: 7px 0 0; } .part h2 { margin-bottom: 2px; }
    .mbar { width: 100%; border-collapse: collapse; margin-top: 3px; } table.grid .mbar td { height: 5px; padding: 0; border: 0; font-size: 1px; line-height: 5px; }
    .key { font-size: 7.5pt; color: #4b5563; margin-top: 4px; } .key span { padding: 0 6px; font-size: 6pt; }
    .shots { width: 100%; border-collapse: separate; border-spacing: 4px 0; } .shot { width: 33%; padding: 5px; vertical-align: top; text-align: center; border: 1px solid #D5DCE5; } .shot.none { border: 0; }
    .sign { margin-top: 12px; }
</style>
<table class="way"><tr>@foreach($report->progress() as $s)<td class="{{ $s['state'] }}"><strong>{{ $s['label'] }}</strong><br>{{ $s['state'] === 'next' ? 'Not yet' : (implode(', ', array_filter([$s['by'], local_time($s['at'], 'j M Y H:i')])) ?: ' ') }}</td>@endforeach</tr></table>
<table class="meta" style="width:100%">
    @foreach(array_chunk([
        ['Project', $report->project->code.' · '.$report->project->name], ['Status', $report->statusLabel()],
        ['Location', $report->project->location ?: '-'], ['Submitted by', $report->submitter ? $report->submitter->name.', '.local_time($report->submitted_at) : 'Not submitted yet'],
        ['Project manager', $report->project->manager?->name ?? '-'], ['Workers on site', $report->workers ?? '-'],
        ['Weather', $report->weather ?: '-'],
    ], 2) as $pair)<tr>@foreach($pair as [$k, $v])<td class="k" style="width:17%">{{ $k }}</td><td @if(count($pair) === 1) colspan="3" @else style="width:33%" @endif>{{ $v }}</td>@endforeach</tr>@endforeach
    @unless($report->isDaily())<tr><td class="k">Daily reports</td><td colspan="3">{{ $dailies->count() }} of {{ (int) $report->period_start->diffInDays($report->period_end) + 1 }} days{{ $dailies->isNotEmpty() ? ': '.$dailies->map(fn ($d) => $d->period_start->format('j M'))->implode(', ') : '' }}</td></tr>@endunless
</table>
@if($report->manager_summary)<h2 style="margin-top:12px">Project manager's summary</h2><div class="note">{!! nl2br(e($report->manager_summary)) !!}</div>@endif
@foreach(\App\Models\SiteReport::SECTIONS as $field => $label)
    @if($report->{$field})<div class="part"><h2>{{ $label }}</h2>{!! nl2br(e($report->{$field})) !!}</div>@endif
@endforeach
@if($rows->isNotEmpty())
<h2 style="margin-top:14px">Materials used and balance on site</h2>
<div class="key"><span style="background:#257de0">&nbsp;</span> Used &nbsp;&nbsp; <span style="background:#c5dcf6">&nbsp;</span> Left on site &nbsp;&nbsp; <span style="background:#B42318">&nbsp;</span> Missing in the count</div>
<table class="grid">
    <thead><tr><th>Material</th><th>Unit</th><th class="num">Before</th><th class="num">Received</th><th class="num">Returned</th><th class="num">Used</th><th class="num">Counted</th><th class="num">Difference</th><th class="num">Balance</th></tr></thead>
    <tbody>@foreach($rows as $r)
        @php
            $bar = ['#257de0' => max(0, (float) $r->used), '#c5dcf6' => max(0, (float) $r->balance)];
            $bar['#B42318'] = max(0, (float) $r->opening + (float) $r->received - (float) $r->returned - array_sum($bar));
            $sum = array_sum($bar);
        @endphp
        <tr><td style="width:27%">{{ $r->item->name }}@if($r->note)<br><span class="muted">{{ $r->note }}</span>@endif
            @if($sum > 0)<table class="mbar"><tr>@foreach($bar as $colour => $amount)@if($amount > 0)<td style="width:{{ max(1, round($amount / $sum * 100, 1)) }}%; background:{{ $colour }}">&nbsp;</td>@endif @endforeach</tr></table>@endif</td><td>{{ $r->item->unit->abbreviation }}</td>
        <td class="num">{{ qty($r->opening) }}</td><td class="num">{{ qty($r->received) }}</td><td class="num">{{ qty($r->returned) }}</td><td class="num">{{ qty($r->used) }}</td>
        <td class="num">{{ $r->counted === null ? '-' : qty($r->counted) }}</td><td class="num">{{ bccomp($r->difference, '0', 3) === 0 ? '-' : qty($r->difference) }}</td><td class="num"><strong>{{ qty($r->balance) }}</strong></td></tr>@endforeach</tbody>
</table>
@endif
@if($photos->isNotEmpty() || $morePhotos > 0)
{{-- The heading and the first row stay on one page. --}}
@if($photos->isEmpty())<h2 style="margin-top:10px">Photos</h2>@endif
@foreach($photos->chunk(3) as $row)<div style="page-break-inside:avoid">@if($loop->first)<h2 style="margin-top:10px">Photos</h2>@endif
<table class="shots"><tr>@foreach($row as $p)
    <td class="shot"><img src="{{ $p->data }}" alt="" style="max-width:190px; max-height:110px"><br><span class="muted" style="font-size:7.5pt">{{ $p->photo->kindLabel() }}{{ $p->photo->caption ? ': '.$p->photo->caption : '' }}<br>{{ local_time($p->photo->created_at) }}</span></td>
@endforeach @for($i = $row->count(); $i < 3; $i++)<td class="shot none"></td>@endfor</tr></table></div>@endforeach
@if($morePhotos > 0)<p class="muted">{{ $morePhotos }} more photo(s) can be seen in the system.</p>@endif
@endif
<table class="sign"><tr><td>Site team</td><td>Project manager</td><td>Date</td></tr></table>
@endsection
